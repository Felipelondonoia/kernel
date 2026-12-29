// Validación en navegador del módulo Admisiones y matrícula (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium, devices } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok, extra = '') => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ` (${extra})` : '')); };
  const errors = [];
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `admisiones-${name}.png`), fullPage });
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const toast = async (page, re) => page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const ctxOpts = { viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO', acceptDownloads: true };
  const session = async (email, opts = {}) => {
    const ctx = await browser.newContext({ ...ctxOpts, ...opts });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.waitForURL(/dashboard|cambiar/);
    const api = async (method, url, data) => {
      const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value;
      const r = await page.request.fetch(BASE + '/api/v1' + url, { method, data, headers: { Accept: 'application/json', Referer: BASE + '/', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) } });
      return { status: r.status(), body: await r.json().catch(() => null) };
    };
    return { ctx, page, api };
  };
  const pdf = path.join(os.tmpdir(), 'admision-demo.pdf');
  fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n');

  const reqs = ['Registro civil de nacimiento', 'Documento de identidad del aspirante', 'Certificado de notas del último año cursado', 'Certificado de comportamiento', 'Certificado de afiliación a EPS', 'Documento de identidad del acudiente'];
  const pick = async (page, combo, option) => { await page.getByRole('combobox', { name: combo }).click(); await page.getByRole('option', { name: option, exact: true }).click(); };

  // ── Sin enlace de secretaría no hay inscripción ─────────────────────
  const pub = await browser.newContext({ ...devices['iPhone 13'], timezoneId: 'America/Bogota', locale: 'es-CO' });
  const p = await pub.newPage();
  p.on('pageerror', (e) => errors.push(e.message));
  // Precalienta el servidor de desarrollo (la primera carga tras sembrar la base es lenta).
  await p.goto(BASE + '/inscripciones/DEMO');
  await p.getByTestId('closed').waitFor({ timeout: 45000 }).catch(() => p.reload());
  check('sin invitación, el formulario pide el enlace de secretaría', await seen(p.getByText(/enlace personal que envía la secretaría/)) && (await p.getByRole('button', { name: /Enviar pre-inscripción/ }).count()) === 0);

  // ── Paso 0. Secretaría envía el enlace por correo ───────────────────
  const s = await session('secretaria@sige.test');
  await s.page.getByRole('link', { name: 'Admisiones y matrícula' }).click();
  await s.page.waitForURL(/\/matricula/);
  check('el resumen muestra cupos por grado', await seen(s.page.locator('[data-level="Sexto"]')) && await seen(s.page.getByText('Cupos libres')));
  await shot(s.page, 'resumen', true);
  await s.page.getByRole('tab', { name: 'Invitaciones' }).click();
  check('lista los enlaces enviados y su estado', await seen(s.page.locator('[data-invitation="aspirante12@familia.test"]', { hasText: 'Enviada' })) && await seen(s.page.getByText('Inscrito').first()));
  await s.page.getByLabel('Nombre del acudiente').fill('Diana Villegas');
  await s.page.getByLabel('Correo electrónico').fill('diana.villegas@familia.test');
  await pick(s.page, 'Grado al que aspira', 'Sexto');
  await s.page.getByRole('button', { name: /Enviar enlace/ }).click();
  check('secretaría envía el enlace por correo', await seen(s.page.getByTestId('invite-result').getByText(/Correo enviado a diana.villegas@familia.test/)));
  const inviteUrl = await s.page.getByLabel('Enlace de inscripción').inputValue();
  check('el enlace es personal', /\/inscripciones\/DEMO\?invitacion=[A-Za-z0-9]{40}$/.test(inviteUrl));
  await shot(s.page, 'invitaciones', true);

  // ── La familia carga la información básica desde el celular ─────────
  await p.goto(inviteUrl.replace(/^https?:\/\/[^/]+/, BASE));
  check('con el enlace abre el formulario con el correo y el grado', await seen(p.getByText('Diana Villegas')) && (await p.getByLabel('Correo electrónico').inputValue()) === 'diana.villegas@familia.test');
  await shot(p, 'formulario', true);
  await p.getByRole('button', { name: /Enviar pre-inscripción/ }).click();
  check('no envía sin la autorización de datos (Ley 1581)', await seen(p.getByText(/Debe autorizar el tratamiento/)));
  await p.locator('#f-document_number').fill('1104009999');
  await p.getByLabel('Primer nombre').fill('Sara');
  await p.getByLabel('Primer apellido').fill('Villegas');
  await p.getByLabel('Fecha de nacimiento').fill('2015-06-15');
  await p.locator('#f-guardian_document_number').fill('43999999');
  await p.getByLabel('Nombres').fill('Diana');
  await p.getByLabel('Apellidos').fill('Villegas');
  await pick(p, 'Parentesco', 'Madre');
  await p.getByLabel('Celular').fill('3005550000');
  await p.getByRole('checkbox', { name: 'Autorizo el tratamiento de datos' }).click();
  await p.getByRole('button', { name: /Enviar pre-inscripción/ }).click();
  const codeOk = await seen(p.getByTestId('tracking-code'));
  const code = codeOk ? (await p.getByTestId('tracking-code').textContent()).trim() : '';
  check('entrega un código de seguimiento y lo envía por correo', /^A27-[A-Z0-9]{6}$/.test(code) && await seen(p.getByText(/También le enviamos el enlace/)), code);
  await shot(p, 'recibida');
  await p.getByRole('link', { name: 'Cargar los documentos' }).click();
  await p.waitForURL(/seguimiento/);
  check('el seguimiento muestra el estado sin cuenta', await seen(p.getByText('Pre-inscrito')));
  const bad = path.join(os.tmpdir(), 'virus.exe');
  fs.writeFileSync(bad, 'x');
  await p.locator(`[data-requirement="${reqs[0]}"] input[type=file]`).setInputFiles(bad);
  check('rechaza formatos no permitidos', await toast(p, /Formato no permitido/));
  for (const r of reqs) {
    await p.locator(`[data-requirement="${r}"] input[type=file]`).setInputFiles(pdf);
    await toast(p, new RegExp(`${r.slice(0, 15)}.*cargado`));
  }
  check('la familia carga los documentos obligatorios', await seen(p.locator(`[data-requirement="${reqs[5]}"]`, { hasText: 'Por revisar' })));
  const trackUrl = p.url();
  const reuse = await p.request.get(`${BASE}/api/v1/public/admissions/DEMO?invitacion=${inviteUrl.split('=').pop()}`, { headers: { Accept: 'application/json' } });
  check('el enlace de invitación sirve una sola vez', (await reuse.json()).data.open === false);

  // ── Paso 1. Secretaría recibe documentos y agenda las citas ─────────
  await s.page.getByRole('tab', { name: 'Aspirantes' }).click();
  check('el aspirante nuevo aparece en la lista', await seen(s.page.locator('[data-applicant="Sara Villegas"]')));
  await shot(s.page, 'aspirantes');
  await s.page.getByRole('link', { name: 'Sara Villegas', exact: true }).click();
  await s.page.waitForURL(/aspirantes\/\d+/);
  const applicantUrl = s.page.url();
  check('secretaría no cambia el estado ni hace el test', await seen(s.page.getByText('El estado lo cambia coordinación académica.')) && (await s.page.getByRole('button', { name: /^Admitir$/ }).count()) === 0 && (await s.page.getByRole('button', { name: 'Guardar test' }).count()) === 0);
  const first = s.page.locator(`[data-requirement="${reqs[0]}"]`);
  await first.getByRole('button', { name: /Rechazar/ }).click();
  await first.getByLabel(/Motivo del rechazo/).fill('La copia está cortada.');
  await first.getByRole('button', { name: 'Rechazar' }).last().click();
  check('rechaza un documento con motivo', await toast(s.page, /rechazado/));
  for (const r of reqs.slice(1)) {
    await s.page.locator(`[data-requirement="${r}"]`).getByRole('button', { name: /Aprobar/ }).click();
    await toast(s.page, new RegExp(`${r.slice(0, 15)}.*aprobado`));
  }
  check('aprueba los demás documentos', await seen(s.page.getByText(/4 de 5 obligatorios aprobados/)));
  await p.goto(trackUrl);
  check('la familia ve el motivo del rechazo', await seen(p.getByText('Rechazado: La copia está cortada.')));
  await p.locator(`[data-requirement="${reqs[0]}"] input[type=file]`).setInputFiles(pdf);
  check('la familia reemplaza el documento', await toast(p, /cargado/));
  await s.page.reload();
  await s.page.locator(`[data-requirement="${reqs[0]}"]`).getByRole('button', { name: /Aprobar/ }).click();
  check('quedan aprobados todos los obligatorios', await seen(s.page.getByText(/5 de 5 obligatorios aprobados/)));
  await s.page.getByLabel('Fecha de la entrevista con psicología').fill('2027-01-12T08:00');
  await pick(s.page, 'Psicóloga u orientador', 'Orientación Escolar Demo');
  await s.page.getByLabel('Lugar de la entrevista').fill('Oficina de psicología');
  await s.page.getByLabel('Fecha de la cita con coordinación').fill('2027-01-13T10:00');
  await pick(s.page, 'Coordinador académico', 'Coordinación Académica Demo');
  await s.page.getByLabel('Lugar de la cita con coordinación').fill('Coordinación académica');
  await s.page.getByRole('button', { name: 'Agendar citas' }).click();
  check('agenda la entrevista con psicología y la cita con coordinación', await toast(s.page, /Citas guardadas/) && await seen(s.page.locator('[data-step="citas"][data-done="true"]')));
  check('el aspirante pasa a «En proceso»', await seen(s.page.getByText('En proceso').first()));
  await p.reload();
  check('la familia ve sus dos citas', await seen(p.getByText(/Entrevista con psicología:/)) && await seen(p.getByText(/Cita con coordinación académica:/)));

  // ── Paso 2. Psicología registra el test de la entrevista ────────────
  const o = await session('orientacion@sige.test');
  await o.page.goto(applicantUrl);
  const saveTest = o.page.getByRole('button', { name: 'Guardar test' });
  check('psicología ve el test pendiente y no puede guardarlo incompleto', await seen(saveTest) && await saveTest.isDisabled());
  for (const q of await o.page.locator('[data-question]').all()) {
    if (await q.getByRole('radiogroup').count()) await q.getByRole('radio', { name: '4' }).click();
    else await q.locator('textarea').fill('Respuesta de prueba en la entrevista.');
  }
  await pick(o.page, 'Concepto de la entrevista', 'Favorable con recomendaciones');
  await o.page.getByLabel(/Recomendaciones para coordinación/).fill('Acompañar la adaptación durante el primer periodo.');
  await o.page.getByLabel(/Notas privadas de psicología/).fill('Notas reservadas de prueba.');
  await shot(o.page, 'test-psicologia', true);
  await saveTest.click();
  check('psicología guarda el test y la ruta avanza', await toast(o.page, /Test de la entrevista guardado/) && await seen(o.page.locator('[data-step="test"][data-done="true"]')));
  check('psicología no valida ni admite', (await o.page.getByRole('button', { name: /^Admitir$/ }).count()) === 0 && (await o.page.getByRole('button', { name: 'Guardar validación' }).count()) === 0);

  // ── Pasos 3 y 4. Coordinación valida, fija compromisos y admite ─────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(applicantUrl);
  check('coordinación ve el concepto y las recomendaciones, no el test', await seen(c.page.getByTestId('interview-concept').getByText('Favorable con recomendaciones'))
    && (await c.page.getByText('Respuesta de prueba en la entrevista.').count()) === 0 && (await c.page.getByText('Notas reservadas').count()) === 0);
  check('no puede admitir antes de validar', await seen(c.page.getByTestId('blockers')) && await c.page.getByRole('button', { name: /^Admitir$/ }).isDisabled());
  await pick(c.page, 'Resultado de la validación', 'Cumple con compromisos');
  await c.page.getByRole('textbox', { name: 'Compromiso 1' }).fill('Asistir a la escuela de padres');
  await c.page.getByRole('button', { name: /Agregar compromiso/ }).click();
  await c.page.getByRole('textbox', { name: 'Compromiso 2' }).fill('Nivelación en matemáticas');
  await c.page.getByRole('checkbox', { name: 'La familia aceptó los compromisos' }).click();
  await c.page.getByRole('button', { name: 'Guardar validación' }).click();
  check('coordinación registra la validación y los compromisos', await toast(c.page, /Validación guardada/) && await seen(c.page.getByText('Aceptados por la familia')));
  await c.page.getByRole('button', { name: /^Admitir$/ }).click();
  check('coordinación cambia el estado a admitido', await toast(c.page, /admitido/) && await seen(c.page.locator('[data-step="estado"][data-done="true"]')));
  check('no se matricula sin el pago verificado', await c.page.getByRole('button', { name: /Matricular en/ }).isDisabled());
  const noSeat = (await c.api('GET', '/admissions/applicants?status=waitlisted')).body.data.rows[0];
  const wl = await c.api('POST', `/admissions/applicants/${noSeat.id}/decision`, { decision: 'admitted' });
  check('no deja admitir sin cupo', wl.status === 422, wl.body?.code);

  // ── Paso 5. La familia sube el soporte; secretaría verifica ─────────
  await p.reload();
  check('la familia ve los compromisos y las instrucciones de pago', await seen(p.getByText('Nivelación en matemáticas')) && await seen(p.getByText(/cuenta de ahorros/)));
  check('la familia no ve el test ni las notas', (await p.getByText('Respuesta de prueba').count()) === 0 && (await p.getByText('Notas reservadas').count()) === 0 && (await p.getByText('Acompañar la adaptación').count()) === 0);
  await p.getByLabel('Referencia').fill('PSE-0001');
  await p.getByLabel('Archivo del soporte de pago').setInputFiles(pdf);
  check('la familia carga el soporte de pago', await toast(p, /Soporte cargado/) && await seen(p.getByText('Por verificar')));
  check('no ofrece otro soporte mientras se verifica el que cubre el valor', (await p.getByRole('button', { name: /Cargar soporte de pago/ }).count()) === 0);
  await shot(p, 'seguimiento-pago', true);
  await s.page.goto(applicantUrl);
  await s.page.getByTestId('payment-card').getByRole('button', { name: /Verificar/ }).click();
  check('secretaría verifica el pago', await toast(s.page, /Pago verificado/) && await seen(s.page.locator('[data-step="pago"][data-done="true"]')));
  check('secretaría no matricula: lo hace coordinación', await seen(s.page.getByText('La matrícula la formaliza coordinación académica.')));
  await shot(s.page, 'aspirante', true);

  // ── Coordinación matricula ───────────────────────────────────────────
  await c.page.reload();
  await c.page.getByRole('button', { name: /Matricular en/ }).click();
  check('al matricular muestra una sola vez la contraseña temporal', await seen(c.page.getByTestId('temp-password')));
  const temp = (await c.page.getByTestId('temp-password').textContent()).trim();
  await shot(c.page, 'cuenta');
  await c.page.getByRole('button', { name: 'Listo' }).click();
  check('la ruta queda completa', (await c.page.locator('[data-step][data-done="false"]').count()) === 0);
  const [dl] = await Promise.all([c.page.waitForEvent('download'), c.page.getByRole('button', { name: /Hoja de matrícula/ }).click()]);
  const sheet = path.join(os.tmpdir(), 'hoja.pdf');
  await dl.saveAs(sheet);
  check('descarga la hoja de matrícula en PDF', fs.readFileSync(sheet).subarray(0, 4).toString() === '%PDF');
  const tr = await session('tesoreria@sige.test');
  const acct = await tr.api('GET', '/finance/payments?search=Villegas');
  check('el pago verificado queda registrado en Finanzas', (acct.body?.data ?? []).some((r) => JSON.stringify(r).includes('Villegas')), String(acct.status));
  await p.reload();
  check('la familia ve que quedó matriculado', await seen(p.getByText('Matriculado')));
  const fresh = await browser.newContext(ctxOpts);
  const fp = await fresh.newPage();
  await fp.goto(BASE + '/login');
  await fp.fill('#email', 'diana.villegas@familia.test'); await fp.fill('#password', temp);
  await fp.click('button:has-text("Ingresar")');
  fp.on('pageerror', (e) => errors.push(e.message));
  check('con la contraseña temporal solo puede crear una propia', await fp.waitForURL(/cambiar-contrasena/, { timeout: 15000 }).then(() => true, () => false) && await seen(fp.getByText('Cree su contraseña')));
  await fp.goto(BASE + '/estudiantes');
  check('no puede saltarse el cambio de contraseña', await fp.waitForURL(/cambiar-contrasena/, { timeout: 15000 }).then(() => true, () => false));
  const blocked = await fp.request.get(BASE + '/api/v1/dashboard/summary', { headers: { Accept: 'application/json', Referer: BASE + '/' } });
  check('el servidor también la bloquea', blocked.status() === 403);
  await shot(fp, 'cambiar-contrasena');
  await fp.getByLabel('Contraseña temporal').fill(temp);
  await fp.getByLabel('Nueva contraseña', { exact: true }).fill('FamiliaVillegas2027');
  await fp.getByLabel('Confirme la nueva contraseña').fill('FamiliaVillegas2027');
  await fp.getByRole('button', { name: /Guardar la contraseña/ }).click();
  await fp.waitForURL(/dashboard/, { timeout: 15000 }).catch(() => {});
  await fp.goto(BASE + '/estudiantes');
  check('con su contraseña nueva entra y ve a su hija', await seen(fp.getByText(/Villegas/)));
  const famFinance = await fp.request.get(BASE + '/api/v1/finance/family', { headers: { Accept: 'application/json', Referer: BASE + '/' } });
  check('la familia ve la matrícula pagada en su estado de cuenta', JSON.stringify(await famFinance.json().catch(() => ({}))).match(/paid|Pagad/) !== null, String(famFinance.status()));

  // ── Renovaciones ─────────────────────────────────────────────────────
  await s.page.goto(BASE + '/matricula?vista=renovaciones');
  check('lista las renovaciones con la promoción de la comisión', await seen(s.page.getByText('Pendiente de nivelación')) && await seen(s.page.getByText('Se gradúa')));
  await shot(s.page, 'renovaciones');
  await c.page.goto(BASE + '/matricula?vista=renovaciones');
  await c.page.getByRole('combobox', { name: 'Promoción' }).click();
  await c.page.getByRole('option', { name: 'Pendientes de nivelación' }).click();
  const pendingRow = c.page.locator('[data-student]').filter({ has: c.page.getByRole('combobox', { name: /Resolver la promoción/ }) }).first();
  await pendingRow.getByRole('combobox').click();
  await c.page.getByRole('option', { name: /Promovido/ }).click();
  check('coordinación resuelve una promoción pendiente', await toast(c.page, /Promoción resuelta/));

  // Familia antigua confirma desde el celular.
  const f = await session('acudiente@sige.test', { ...devices['iPhone 13'] });
  await f.page.getByRole('link', { name: 'Renovar matrícula' }).first().click().catch(() => f.page.goto(BASE + '/renovar-matricula'));
  await f.page.waitForURL(/renovar-matricula/);
  const paola = f.page.locator('[data-child^="Paola"]');
  check('la familia ve a sus hijos con el grado al que pasan', await seen(paola.getByText(/Pasa a séptimo/)));
  await shot(f.page, 'familia', true);
  await paola.getByRole('button', { name: 'Sí, continúa en el colegio' }).click();
  await paola.getByLabel(/Dirección de/).fill('Carrera 45 # 10-20');
  await paola.getByRole('button', { name: /Confirmar la renovación/ }).click();
  check('la familia confirma y actualiza la dirección', await toast(f.page, /continúa/) && await seen(paola.getByText(/Confirmó la renovación/)));
  const other = (await c.api('GET', '/admissions/renewals?status=confirmed')).body.data.rows.find((r) => !r.student.includes('Benav'));
  const forbidden = await f.api('POST', `/admissions/renewals/${other.id}/answer`, { continue: false, reason: 'prueba' });
  check('la familia no responde por estudiantes ajenos', forbidden.status === 403);

  // Secretaría matricula por lotes.
  await s.page.reload();
  await s.page.getByRole('combobox', { name: 'Estado' }).click();
  await s.page.getByRole('option', { name: 'Confirmada' }).click();
  await s.page.getByLabel('Buscar estudiante').fill('Paola');
  await s.page.getByRole('checkbox', { name: /Seleccionar a .*Paola/ }).click();
  await s.page.getByRole('button', { name: /Matricular en Año lectivo 2027/ }).click();
  await s.page.getByRole('dialog').getByRole('button', { name: 'Matricular' }).click();
  check('matricula por lotes en el año siguiente', await seen(s.page.getByRole('dialog').getByText(/1 matriculados/)));
  await s.page.getByRole('dialog').getByRole('button', { name: 'Listo' }).click();
  await f.page.reload();
  check('la familia ve el grupo y la hoja de matrícula', await seen(paola.getByRole('button', { name: /Hoja de matrícula/ })));
  const fam = (await f.api('GET', '/admissions/family')).body.data.children.find((x) => x.name.startsWith('Paola'));
  const cur = (await f.api('GET', `/students/${fam.student_id}`)).body?.data;
  check('la matrícula del año en curso no cambia', JSON.stringify(cur ?? {}).includes('601'));

  // ── Permisos ─────────────────────────────────────────────────────────
  const t = await session('docente@sige.test');
  check('el docente no entra a admisiones', (await t.api('GET', '/admissions/overview')).status === 403 && (await t.page.getByRole('link', { name: 'Admisiones y matrícula' }).count()) === 0);
  await c.page.goto(BASE + '/matricula?vista=configuracion');
  check('coordinación ve la configuración del año y los documentos', await seen(c.page.getByTestId('setup-status')) && await seen(c.page.locator('[data-requirement-row]')));
  await shot(c.page, 'configuracion', true);
  await o.page.goto(BASE + '/matricula?vista=configuracion');
  check('psicología edita las preguntas del test', await seen(o.page.getByLabel('Pregunta 13')) && await seen(o.page.getByRole('button', { name: 'Guardar test' })));

  await t.page.getByRole('button', { name: 'Menú de usuario' }).click();
  await t.page.getByRole('menuitem', { name: 'Cambiar contraseña' }).click();
  check('cualquier usuario cambia su contraseña desde el menú', await seen(t.page.getByLabel('Contraseña actual')));

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const ok = results.filter((r) => r[1]).length;
  console.log(`${ok}/${results.length} verificaciones`);
  process.exit(ok === results.length ? 0 : 1);
})();
