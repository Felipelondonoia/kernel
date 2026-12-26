// Validación en navegador del módulo Convivencia (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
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
  const shot = (page, name) => page.screenshot({ path: path.join(OUT, `convivencia-${name}.png`), fullPage: true });

  const session = async (email, viewport = { width: 1440, height: 950 }) => {
    const ctx = await browser.newContext({ viewport, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.waitForURL(/dashboard/);
    const api = async (method, url, data) => {
      const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value;
      const r = await page.request.fetch(BASE + '/api/v1' + url, { method, data, headers: { Accept: 'application/json', Referer: BASE + '/', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) } });
      return { status: r.status(), body: await r.json().catch(() => null) };
    };
    return { ctx, page, api };
  };
  const toast = async (page, re) => { await page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 8000 }); return true; };
  const choose = async (page, label, option) => { await page.getByLabel(label, { exact: true }).click(); await page.getByRole('option', { name: option, exact: true }).click(); };
  const dialog = (page) => page.getByRole('dialog');

  // ── Coordinación: lista ───────────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.getByRole('link', { name: 'Convivencia', exact: true }).click();
  await c.page.getByRole('heading', { name: 'Convivencia' }).waitFor();
  await c.page.getByRole('link', { name: 'Burlas repetidas y exclusión en el descanso' }).waitFor();
  const rows = await c.page.locator('tbody tr').count();
  check('coordinación ve los casos activos', rows === 3, `${rows} filas`);
  check('aviso de casos con pasos vencidos', await c.page.getByRole('status').filter({ hasText: /pasos de la ruta vencidos/ }).isVisible());
  check('no ve la bandeja de orientación', !(await c.page.getByRole('link', { name: 'Remisiones' }).count()));
  await shot(c.page, 'lista');

  // ── Detalle del caso tipo II ──────────────────────────────────────────
  await c.page.getByRole('link', { name: 'Burlas repetidas y exclusión en el descanso' }).click();
  await c.page.getByText('Ruta de atención', { exact: true }).waitFor();
  const caseId = Number(c.page.url().split('/').pop());
  const descargos = c.page.getByTestId('step-descargos');
  check('el paso de descargos aparece vencido', await descargos.getByText('Vencido').isVisible());
  check('la respuesta de orientación es reservada', await c.page.getByText('Sin remisiones.').count() === 0 && await c.page.getByText('Orientación escolar').first().isVisible());

  await c.page.getByRole('button', { name: 'Descargos' }).click();
  await dialog(c.page).getByLabel('Descargos', { exact: true }).fill('Dice que no sabía que a la compañera le afectaba tanto y acepta ofrecer disculpas.');
  await dialog(c.page).getByRole('button', { name: 'Registrar' }).click();
  check('registra descargos en la bitácora', await toast(c.page, 'Descargos registrados.'));
  await descargos.getByRole('button', { name: 'Registrar' }).click();
  await dialog(c.page).getByLabel('Constancia (opcional)').fill('Se escuchó por separado a la afectada, al presunto responsable y a la testigo.');
  await dialog(c.page).getByRole('button', { name: 'Guardar' }).click();
  await toast(c.page, 'Ruta actualizada.');
  await c.page.getByTestId('step-descargos').getByText('Cumplido').waitFor();
  check('el paso queda cumplido y deja de estar vencido', !(await c.page.getByTestId('step-descargos').getByText('Vencido').count()));

  await c.page.getByRole('button', { name: 'Citar' }).click();
  await choose(c.page, 'Estudiante', /presunto responsable/i);
  await dialog(c.page).getByLabel('Fecha y hora').fill('2027-02-03T08:00');
  await dialog(c.page).getByLabel('Motivo').fill('Seguimiento a los compromisos y acciones restaurativas.');
  await dialog(c.page).getByRole('button', { name: 'Programar citación' }).click();
  check('programa una citación al acudiente', await toast(c.page, 'Citación programada.'));

  await c.page.getByRole('button', { name: /Cerrar caso/ }).click();
  await dialog(c.page).getByLabel('Resumen de cierre').fill('Intento de cierre con pasos pendientes en la ruta.');
  await dialog(c.page).getByRole('button', { name: /Cerrar caso/ }).click();
  const alert = dialog(c.page).getByRole('alert');
  await alert.waitFor();
  check('no deja cerrar con pasos pendientes y dice cuáles', /Pendientes: .*comité/i.test(await alert.innerText()), (await alert.innerText()).slice(0, 80));
  await dialog(c.page).getByRole('button', { name: 'Cancelar' }).click();
  await shot(c.page, 'detalle');

  // ── Docente: reporta desde una novedad de clase ──────────────────────
  const t = await session('docente@sige.test');
  const mine = (await t.api('GET', '/coexistence/cases')).body;
  check('el docente solo ve los casos que reportó', mine.data.length === 1 && mine.data[0].access === 'reporter', `${mine.data.length}`);
  let target;
  for (const date of ['2026-11-24', '2026-11-23', '2026-11-20']) {
    const day = (await t.api('GET', `/my-day?date=${date}`)).body.data;
    for (const cl of day.classes.filter((x) => x.session)) {
      const d = (await t.api('GET', `/class-sessions/${cl.session.id}`)).body.data;
      const st = d.students.find((s) => s.notes.some((n) => n.tone === 'negative' && !n.case));
      if (st) { target = { sid: d.id, st, note: st.notes.find((n) => n.tone === 'negative' && !n.case) }; break; }
    }
    if (target) break;
  }
  await t.page.goto(`${BASE}/mis-clases/clase/${target.sid}`);
  const link = t.page.getByRole('link', { name: `Abrir caso de convivencia por ${target.note.label}` }).first();
  await link.waitFor();
  await link.click();
  await t.page.getByRole('heading', { name: 'Reportar situación de convivencia' }).waitFor();
  check('el formulario llega con el estudiante de la novedad', await t.page.getByText(target.st.student.name.split(',')[0].split(' ')[0]).first().isVisible() && await t.page.getByText(/vinculado a la novedad/).isVisible());
  await choose(t.page, 'Categoría', 'Conflicto entre estudiantes');
  await t.page.getByLabel('Título breve').fill('Discusión en clase por un material');
  await t.page.getByLabel('Descripción de los hechos').fill('Dos estudiantes discutieron por un material de trabajo y se dijeron palabras ofensivas; se separaron y la clase continuó.');
  await t.page.getByRole('button', { name: 'Abrir caso' }).click();
  await toast(t.page, /Caso CONV-2026-\d+ abierto/);
  await t.page.getByText('Usted reportó esta situación').waitFor();
  check('el docente ve la vista de quien reporta, sin bitácora ni acciones', !(await t.page.getByText('Bitácora').count()) && !(await t.page.getByRole('button', { name: 'Registrar' }).count()));
  const newCode = (await t.page.locator('p', { hasText: /CONV-2026-\d+/ }).first().innerText()).match(/CONV-2026-\d+/)[0];
  await shot(t.page, 'reporte-docente');
  await t.page.goto(`${BASE}/mis-clases/clase/${target.sid}`);
  const linked = await t.page.getByRole('link', { name: newCode }).first().waitFor({ timeout: 10000 }).then(() => true, () => false);
  const apiNote = (await t.api('GET', `/class-sessions/${target.sid}`)).body.data.students.flatMap((s) => s.notes).find((n) => n.id === target.note.id);
  check('la novedad queda enlazada al caso', linked && apiNote.case?.code === newCode && !apiNote.can_delete, newCode);

  // ── Coordinación: asigna responsable y cierra el caso tipo I del docente ─
  const created = (await c.api('GET', `/coexistence/cases?search=${newCode}`)).body.data[0];
  await c.page.goto(`${BASE}/convivencia/${created.id}`);
  await c.page.getByRole('button', { name: /Clasificación/ }).click();
  await choose(c.page, 'Responsable', 'Coordinación Académica Demo');
  await dialog(c.page).getByRole('button', { name: 'Guardar' }).click();
  await toast(c.page, 'Caso actualizado.');
  check('asigna responsable al caso reportado por el docente', await c.page.getByText('Coordinación Académica Demo').first().isVisible());
  for (const s of (await c.api('GET', `/coexistence/cases/${created.id}`)).body.data.steps) {
    await c.api('PATCH', `/coexistence/steps/${s.id}`, { status: 'done', notes: 'Realizado en la mediación.' });
  }
  await c.page.reload();
  await c.page.getByRole('button', { name: /Cerrar caso/ }).click();
  await dialog(c.page).getByLabel('Resumen de cierre').fill('Los estudiantes acordaron compartir el material y se ofrecieron disculpas.');
  await dialog(c.page).getByRole('button', { name: /Cerrar caso/ }).click();
  await toast(c.page, 'Caso cerrado.');
  check('cierra el caso con la ruta completa', await c.page.getByRole('button', { name: 'Reabrir' }).isVisible() && await c.page.getByText('Cierre', { exact: true }).isVisible());

  // ── Orientación: bandeja de remisiones ────────────────────────────────
  const o = await session('orientacion@sige.test');
  await o.page.getByRole('link', { name: 'Remisiones' }).click();
  await o.page.getByRole('heading', { name: 'Remisiones a orientación' }).waitFor();
  const card = o.page.locator('[data-slot="card"]', { hasText: 'Acompañamiento emocional' }).first();
  await card.waitFor();
  check('orientación recibe la remisión del caso', await card.isVisible());
  await card.getByLabel('Estado').click();
  await o.page.getByRole('option', { name: 'Atendida' }).click();
  await card.getByLabel('Respuesta (reservada)').fill('Dos sesiones de acompañamiento; la estudiante se siente más tranquila.');
  await card.getByRole('button', { name: 'Guardar' }).click();
  check('orientación registra la atención', await toast(o.page, 'Remisión actualizada.'));
  await shot(o.page, 'remisiones');
  const coordView = (await c.api('GET', `/coexistence/cases/${caseId}`)).body.data.referrals.find((r) => r.destination === 'orientacion');
  check('coordinación ve «Atendida» pero no la respuesta', coordView.status === 'attended' && coordView.response === null && coordView.has_response);

  // ── Acudiente: ficha y vista familiar ────────────────────────────────
  const g = await session('acudiente@sige.test');
  const kids = (await g.api('GET', '/students')).body.data;
  const kid = kids.find((k) => k.full_name.includes('Paola')) ?? kids[0];
  await g.page.goto(`${BASE}/estudiantes/${kid.id}?tab=convivencia`);
  await g.page.getByRole('tab', { name: 'Convivencia' }).waitFor();
  const caseLink = g.page.getByRole('link', { name: 'Acoso escolar (bullying)' });
  await caseLink.waitFor();
  check('la ficha del hijo muestra su caso', await caseLink.isVisible());
  await caseLink.click();
  await g.page.getByText('La institución atiende esta situación').waitFor();
  const familyApi = (await g.api('GET', `/coexistence/cases/${caseId}`)).body.data;
  check('el acudiente no ve descripción, bitácora ni a otros estudiantes',
    !(await g.page.getByText('Bitácora').count()) && familyApi.description === undefined && familyApi.students.length === 1);
  check('el acudiente no ve la citación de otro estudiante y sí el compromiso de la institución', familyApi.citations.length === 0 && familyApi.commitments.length >= 1, `${familyApi.citations.length} citaciones, ${familyApi.commitments.length} compromisos`);
  await shot(g.page, 'acudiente');
  const other = (await g.api('GET', '/coexistence/cases')).body.data;
  check('el acudiente solo lista casos de sus hijos', other.length === 1, `${other.length}`);

  // ── Seguridad ─────────────────────────────────────────────────────────
  check('docente no puede gestionar pasos', (await t.api('PATCH', `/coexistence/steps/${familyApi.steps[0].id}`, { status: 'done' })).status === 403);
  check('docente no ve casos ajenos', (await t.api('GET', `/coexistence/cases/${caseId}`)).status === 403);
  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));

  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
