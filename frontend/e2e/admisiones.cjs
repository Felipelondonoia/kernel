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

  // ── Familia nueva: pre-inscripción pública desde el celular ─────────
  const pub = await browser.newContext({ ...devices['iPhone 13'], timezoneId: 'America/Bogota', locale: 'es-CO' });
  const p = await pub.newPage();
  p.on('pageerror', (e) => errors.push(e.message));
  // Precalienta el servidor de desarrollo (la primera carga tras sembrar la base es lenta).
  await p.goto(BASE + '/inscripciones/DEMO');
  await p.getByRole('heading', { name: /Pre-inscripción/ }).waitFor({ timeout: 45000 }).catch(() => p.reload());
  check('el formulario público abre sin iniciar sesión', await seen(p.getByRole('heading', { name: /Pre-inscripción/ })));
  await shot(p, 'formulario', true);
  await p.getByRole('button', { name: /Enviar pre-inscripción/ }).click();
  check('no envía sin la autorización de datos (Ley 1581)', await seen(p.getByText(/Debe autorizar el tratamiento/)));
  await p.getByRole('combobox', { name: 'Grado' }).click();
  await p.getByRole('option', { name: 'Sexto' }).click();
  await p.locator('#f-document_number').fill('1104009999');
  await p.getByLabel('Primer nombre').fill('Sara');
  await p.getByLabel('Primer apellido').fill('Villegas');
  await p.getByLabel('Fecha de nacimiento').fill('2015-06-15');
  await p.locator('#f-guardian_document_number').fill('43999999');
  await p.getByLabel('Nombres').fill('Diana');
  await p.getByLabel('Apellidos').fill('Villegas');
  await p.getByRole('combobox', { name: 'Parentesco' }).click();
  await p.getByRole('option', { name: 'Madre' }).click();
  await p.getByLabel('Celular').fill('3005550000');
  await p.getByLabel('Correo electrónico').fill('diana.villegas@familia.test');
  await p.getByRole('checkbox', { name: 'Autorizo el tratamiento de datos' }).click();
  await p.getByRole('button', { name: /Enviar pre-inscripción/ }).click();
  const codeOk = await seen(p.getByTestId('tracking-code'));
  const code = codeOk ? (await p.getByTestId('tracking-code').textContent()).trim() : '';
  check('entrega un código de seguimiento', /^A27-[A-Z0-9]{6}$/.test(code), code);
  await shot(p, 'recibida');
  await p.getByRole('link', { name: 'Cargar los documentos' }).click();
  await p.waitForURL(/seguimiento/);
  check('el seguimiento muestra el estado sin cuenta', await seen(p.getByText('Pre-inscrito')));
  const reqs = ['Registro civil de nacimiento', 'Documento de identidad del aspirante', 'Certificado de notas del último año cursado', 'Certificado de afiliación a EPS', 'Documento de identidad del acudiente'];
  const bad = path.join(os.tmpdir(), 'virus.exe');
  fs.writeFileSync(bad, 'x');
  await p.locator(`[data-requirement="${reqs[0]}"] input[type=file]`).setInputFiles(bad);
  check('rechaza formatos no permitidos', await toast(p, /Formato no permitido/));
  for (const r of reqs) {
    await p.locator(`[data-requirement="${r}"] input[type=file]`).setInputFiles(pdf);
    await toast(p, new RegExp(`${r.slice(0, 15)}.*cargado`));
  }
  check('la familia carga los documentos obligatorios', await seen(p.locator(`[data-requirement="${reqs[4]}"]`, { hasText: 'Por revisar' })));
  await shot(p, 'seguimiento', true);
  const trackUrl = p.url();

  // ── Secretaría: revisa documentos ────────────────────────────────────
  const s = await session('secretaria@sige.test');
  await s.page.getByRole('link', { name: 'Admisiones y matrícula' }).click();
  await s.page.waitForURL(/\/matricula/);
  check('el resumen muestra cupos por grado', await seen(s.page.locator('[data-level="Sexto"]')) && await seen(s.page.getByText('Cupos libres')));
  await shot(s.page, 'resumen', true);
  await s.page.getByRole('tab', { name: 'Aspirantes' }).click();
  check('el aspirante nuevo aparece en la lista', await seen(s.page.locator('[data-applicant="Sara Villegas"]')));
  await shot(s.page, 'aspirantes');
  await s.page.getByRole('link', { name: 'Sara Villegas', exact: true }).click();
  await s.page.waitForURL(/aspirantes\/\d+/);
  const applicantUrl = s.page.url();
  check('secretaría no ve el botón de admitir', await seen(s.page.getByText('La decisión la toma coordinación o rectoría.')) && (await s.page.getByRole('button', { name: /^Admitir$/ }).count()) === 0);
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

  // La familia ve el motivo y reemplaza el documento.
  await p.goto(trackUrl);
  check('la familia ve el motivo del rechazo', await seen(p.getByText('Rechazado: La copia está cortada.')));
  await p.locator(`[data-requirement="${reqs[0]}"] input[type=file]`).setInputFiles(pdf);
  check('la familia reemplaza el documento', await toast(p, /cargado/));
  await s.page.reload();
  await s.page.locator(`[data-requirement="${reqs[0]}"]`).getByRole('button', { name: /Aprobar/ }).click();
  check('quedan aprobados todos los obligatorios', await seen(s.page.getByText(/5 de 5 obligatorios aprobados/)));
  await s.page.getByLabel('Fecha y hora').fill('2027-01-12T09:00');
  await s.page.getByLabel('Lugar').fill('Coordinación, bloque A');
  await s.page.getByLabel(/Notas de la entrevista/).fill('Notas reservadas de prueba.');
  await s.page.getByRole('button', { name: 'Programar' }).click();
  check('programa la entrevista', await toast(s.page, /Entrevista programada/));
  await p.reload();
  check('la familia ve la entrevista, no las notas', await seen(p.getByText(/Entrevista:/)) && (await p.getByText('Notas reservadas').count()) === 0);

  // ── Coordinación: admite ─────────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(applicantUrl);
  await c.page.getByRole('button', { name: /^Admitir$/ }).click();
  check('coordinación admite al aspirante', await toast(c.page, /admitido/) && await seen(c.page.getByText('Admitido')));
  await shot(c.page, 'aspirante', true);
  const noSeat = (await c.api('GET', '/admissions/applicants?status=waitlisted')).body.data.rows[0];
  const wl = await c.api('POST', `/admissions/applicants/${noSeat.id}/decision`, { decision: 'admitted' });
  check('no deja admitir sin cupo o sin documentos', wl.status === 422, wl.body?.code);

  // ── Secretaría: matricula y entrega la cuenta ───────────────────────
  await s.page.goto(applicantUrl);
  await s.page.getByRole('button', { name: /Matricular en/ }).click();
  check('al matricular muestra una sola vez la contraseña temporal', await seen(s.page.getByTestId('temp-password')));
  const temp = (await s.page.getByTestId('temp-password').textContent()).trim();
  await shot(s.page, 'cuenta');
  await s.page.getByRole('button', { name: 'Listo' }).click();
  const [dl] = await Promise.all([s.page.waitForEvent('download'), s.page.getByRole('button', { name: /Hoja de matrícula/ }).click()]);
  const sheet = path.join(os.tmpdir(), 'hoja.pdf');
  await dl.saveAs(sheet);
  check('descarga la hoja de matrícula en PDF', fs.readFileSync(sheet).subarray(0, 4).toString() === '%PDF');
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

  await t.page.getByRole('button', { name: 'Menú de usuario' }).click();
  await t.page.getByRole('menuitem', { name: 'Cambiar contraseña' }).click();
  check('cualquier usuario cambia su contraseña desde el menú', await seen(t.page.getByLabel('Contraseña actual')));

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const ok = results.filter((r) => r[1]).length;
  console.log(`${ok}/${results.length} verificaciones`);
  process.exit(ok === results.length ? 0 : 1);
})();
