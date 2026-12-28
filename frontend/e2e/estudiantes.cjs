// Validación en navegador del módulo Estudiantes (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { chromium } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok, extra = '') => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ` (${extra})` : '')); };
  const errors = [];
  const shot = (page, name) => page.screenshot({ path: path.join(OUT, `estudiantes-${name}.png`) });

  const session = async (email) => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO' });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.waitForURL(/dashboard|estudiantes|calificaciones/);
    const api = async (method, url) => {
      const r = await page.request.fetch(BASE + '/api/v1' + url, { method, headers: { Accept: 'application/json', Referer: BASE + '/' } });
      return { status: r.status(), body: await r.json().catch(() => null) };
    };
    return { ctx, page, api };
  };
  const toast = async (page, re) => { await page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 8000 }); return true; };
  const pick = async (page, label, option) => { await page.getByLabel(label, { exact: true }).click(); await page.getByRole('option', { name: option }).first().click(); };

  // ── Secretaría: listado, alta, acudiente hermano, traslado, retiro ─────
  const s = await session('secretaria@sige.test');
  await s.page.getByRole('link', { name: 'Estudiantes' }).click();
  await s.page.getByRole('heading', { name: 'Estudiantes' }).waitFor();
  await s.page.locator('tbody tr').first().waitFor();
  const total = (await s.api('GET', '/students?per_page=1')).body.meta.total;
  check('secretaría ve todos los estudiantes', total === 211, `${total}`);
  await shot(s.page, 'listado');

  await s.page.getByLabel('Buscar estudiante').fill('2026010');
  await s.page.waitForTimeout(700);
  const found = await s.page.locator('tbody tr').count();
  check('búsqueda por código', found >= 1 && found <= 10, `${found} filas`);

  // Alta con acudiente existente (madre de otro estudiante) → se reutiliza la persona
  const sibling = (await s.api('GET', '/students?per_page=1&sort=name')).body.data[0];
  const sib = (await s.api('GET', `/students/${sibling.id}`)).body.data;
  const mother = sib.guardians[0];
  await s.page.goto(BASE + '/estudiantes/nuevo');
  await s.page.getByRole('heading', { name: 'Nuevo estudiante' }).waitFor();
  await s.page.fill('#person-document_number', '1199887766');
  await s.page.fill('#person-first_name', 'Mariana');
  await s.page.fill('#person-last_name', sib.person.last_name);
  await s.page.fill('#person-second_last_name', sib.person.second_last_name ?? '');
  await s.page.fill('#person-birth_date', '2015-05-20');
  await pick(s.page, 'Grupo', /^602/);
  await s.page.fill('#guardians-0-person-document_number', mother.person.document_number);
  await s.page.locator('#guardians-0-person-first_name').click();
  const reused = await s.page.getByText(/ya es acudiente de/).waitFor({ timeout: 6000 }).then(() => true).catch(() => false);
  check('reconoce al acudiente de un hermano por documento', reused);
  check('precarga los datos del acudiente', (await s.page.inputValue('#guardians-0-person-first_name')) === mother.person.first_name);
  await s.page.getByRole('button', { name: 'Guardar' }).first().click();
  await toast(s.page, /registrado con código/);
  await s.page.getByRole('heading', { name: /Mariana/ }).waitFor();
  const newId = Number(s.page.url().split('/').pop());
  const created = (await s.api('GET', `/students/${newId}`)).body.data;
  check('queda matriculado en 602', created.enrollment?.group?.code === '602');
  check('hermanos comparten acudiente', created.guardians[0].siblings.some((x) => x.id === sibling.id));
  await shot(s.page, 'ficha');


  // Traslado
  await s.page.getByRole('button', { name: 'Trasladar' }).click();
  await pick(s.page, 'Nuevo grupo', /^601/);
  await s.page.getByLabel('Motivo').fill('Solicitud de la familia por horario');
  await s.page.getByRole('dialog').getByRole('button', { name: /Trasladar de grupo/ }).click();
  await toast(s.page, /Traslado registrado/);
  check('traslado a 601', (await s.api('GET', `/students/${newId}`)).body.data.enrollment.group.code === '601');

  // Línea de tiempo
  await s.page.getByRole('tab', { name: 'Línea de tiempo' }).click();
  const moved = await s.page.getByText('Traslado del grupo 602 al 601').waitFor({ timeout: 6000 }).then(() => true).catch(() => false);
  check('línea de tiempo registra el traslado', moved);
  await shot(s.page, 'linea-tiempo');

  // Salud: secretaría sí la ve
  check('secretaría ve salud y contexto', await s.page.getByRole('tab', { name: 'Salud y contexto' }).isVisible());

  // Retiro
  await s.page.getByRole('tab', { name: 'Resumen' }).click();
  await s.page.getByRole('button', { name: 'Retirar' }).click();
  await s.page.getByLabel('Motivo').fill('Cambio de ciudad de residencia');
  await s.page.getByRole('dialog').getByRole('button', { name: /Retirar del grupo/ }).click();
  await toast(s.page, /Retiro registrado/);
  check('retiro deja el estado Retirado', (await s.api('GET', `/students/${newId}`)).body.data.status === 'withdrawn');

  // Importación CSV: primero con errores, luego válida
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'csv-'));
  const header = 'tipo_documento;numero_documento;primer_nombre;primer_apellido;segundo_apellido;fecha_nacimiento;sexo;grupo;acudiente_tipo_documento;acudiente_documento;acudiente_nombres;acudiente_apellidos;acudiente_parentesco;acudiente_celular\n';
  const bad = path.join(dir, 'con_errores.csv');
  fs.writeFileSync(bad, header + 'TI;1177001;Lucía;Prueba;Uno;12/02/2015;F;701;CC;1177900;Rosa;Prueba;madre;3001110000\nXX;1177002;Pedro;Prueba;Dos;31/02/2015;M;999;;;;;;\n');
  const good = path.join(dir, 'valido.csv');
  fs.writeFileSync(good, header + 'TI;1177001;Lucía;Prueba;Uno;12/02/2015;F;701;CC;1177900;Rosa;Prueba;madre;3001110000\nTI;1177003;Pablo;Prueba;Uno;03/09/2013;M;801;CC;1177900;Rosa;Prueba;madre;3001110000\n');
  await s.page.goto(BASE + '/estudiantes/importar');
  await s.page.getByRole('heading', { name: 'Importar estudiantes' }).waitFor();
  await s.page.setInputFiles('input[type=file]', bad);
  await s.page.getByRole('button', { name: /Validar/ }).click();
  await s.page.getByText(/errores en 2 filas/).waitFor();
  const errRows = await s.page.locator('tbody tr').count();
  check('importación muestra errores por fila y columna', errRows >= 3, `${errRows} errores`);
  check('con errores no permite importar', await s.page.getByRole('button', { name: /Importar/ }).isDisabled());
  await shot(s.page, 'importar-errores');
  await s.page.setInputFiles('input[type=file]', good);
  await s.page.getByRole('button', { name: /Validar/ }).click();
  await s.page.getByText(/2 de 2 filas válidas/).waitFor();
  await s.page.getByRole('button', { name: /Importar 2 estudiantes/ }).click();
  await s.page.getByText(/Se importaron 2 estudiantes/).waitFor();
  check('importación válida crea 2 estudiantes', (await s.api('GET', '/students?per_page=1')).body.meta.total === 214);
  await shot(s.page, 'importar-ok');

  // ── Docente: solo sus grupos, sin salud; anota en el observador ─────
  const t = await session('docente@sige.test');
  const tList = (await t.api('GET', '/students?per_page=100')).body;
  const tIds = new Set(tList.data.map((x) => x.id));
  // El docente demo dicta en los 7 grupos: ve a todos los matriculados, pero no a los retirados.
  const enrolledNow = (await s.api('GET', '/students?per_page=1&filter[enrollment]=enrolled')).body.meta.total;
  check('docente ve solo estudiantes matriculados en sus grupos', tList.meta.total === enrolledNow, `${tList.meta.total} de ${enrolledNow}`);
  check('docente no ve la ficha de otro estudiante', !tIds.has(newId) && (await t.api('GET', `/students/${newId}`)).status === 403);
  const tStudent = tList.data[0];
  await t.page.goto(BASE + `/estudiantes/${tStudent.id}`);
  await t.page.getByRole('heading', { name: tStudent.full_name }).waitFor();
  check('docente no ve salud y contexto', !(await t.page.getByRole('tab', { name: 'Salud y contexto' }).isVisible()));
  const detail = (await t.api('GET', `/students/${tStudent.id}`)).body.data;
  check('docente no recibe datos sensibles ni dirección', detail.profile === undefined && detail.person.address === null);
  await t.page.getByRole('tab', { name: 'Observador' }).click();
  await t.page.getByRole('button', { name: 'Nueva observación' }).click();
  await pick(t.page, 'Tipo', 'Positiva');
  await t.page.getByLabel('Descripción').fill('Explicó a sus compañeros el ejercicio de fracciones con mucha claridad.');
  await t.page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
  await toast(t.page, /Observación registrada/);
  check('docente registra observación positiva', await t.page.getByText(/Explicó a sus compañeros/).first().waitFor({ timeout: 6000 }).then(() => true).catch(() => false));
  await shot(t.page, 'observador');
  await t.page.getByRole('tab', { name: 'Notas' }).click();
  await t.page.getByText('Notas por asignatura').waitFor();
  await shot(t.page, 'notas');

  // ── Coordinación: salud visible ─────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(BASE + `/estudiantes/${tStudent.id}?tab=salud`);
  const health = await c.page.getByText('Grupo sanguíneo').waitFor({ timeout: 8000 }).then(() => true).catch(() => false);
  check('coordinación ve salud y contexto', health);
  await shot(c.page, 'salud');
  const lucia = (await c.api('GET', '/students?search=Lucía Prueba')).body.data[0];
  const lg = (await c.api('GET', `/students/${lucia.id}/grades`)).body.data.report;
  check('importado queda inscrito en las asignaturas del grupo (planillas)', lg.subjects.length > 0, `${lg.subjects.length} asignaturas`);

  // ── Acudiente: solo su hijo y notas publicadas ─────
  const g = await session('acudiente@sige.test');
  const gList = (await g.api('GET', '/students')).body;
  const kids = await Promise.all(gList.data.map(async (k) => (await g.api('GET', `/students/${k.id}`)).body.data));
  const sameGuardian = kids.every((k) => k.guardians.some((x) => x.full_name === kids[0].guardians.find((y) => y.is_primary).full_name));
  check('acudiente ve solo a sus hijos', gList.meta.total >= 1 && gList.meta.total <= 3 && sameGuardian, `${gList.meta.total} (hermanos)`);
  const kid = gList.data[0];
  const report = (await g.api('GET', `/students/${kid.id}/grades`)).body.data.report;
  const p4 = report.assessment_periods.find((p) => p.sequence === 4);
  check('acudiente no ve el periodo abierto', report.published_only && report.subjects.every((x) => x.periods.find((p) => p.assessment_period_id === p4.id).score === null));
  await g.page.goto(BASE + `/estudiantes/${kid.id}?tab=notas`);
  await g.page.getByText('Notas por asignatura').waitFor();
  await shot(g.page, 'acudiente-notas');
  const gObs = (await g.api('GET', `/students/${kid.id}/observations`)).body.data;
  check('acudiente no ve observaciones confidenciales ni puede anotar', gObs.every((o) => !o.is_confidential) && !kids[0].permissions.create_observation);

  check('sin errores de JavaScript', errors.length === 0, errors.slice(0, 3).join(' | '));
  await browser.close();
  const failed = results.filter((r) => !r[1]);
  console.log(`\n${results.length - failed.length}/${results.length} verificaciones OK`);
  process.exit(failed.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
