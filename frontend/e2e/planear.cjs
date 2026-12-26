// Validación en navegador del módulo Planear (datos ficticios del seeder demo).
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `planear-${name}.png`), fullPage });
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);

  const session = async (email) => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO' });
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
  const toast = async (page, re) => { await page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 15000 }); return true; };
  const clearToasts = (page) => page.locator('[data-sonner-toast]').first().waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
  const planOf = async (s, offeringId, corte = 4) => (await s.api('GET', `/planning/${offeringId}/${corte}`)).body.data;

  // ── Docente ───────────────────────────────────────────────────────────
  const t = await session('docente@sige.test');
  const ov = (await t.api('GET', '/planning')).body.data;
  const byGroup = (subject, group) => ov.rows.find((r) => r.offering.subject.name === subject && r.offering.group.code === group).offering.id;
  const len601 = byGroup('Lengua castellana', '601');
  const len901 = byGroup('Lengua castellana', '901');
  const len1001 = byGroup('Lengua castellana', '1001');
  check('la docente solo ve sus asignaturas', ov.rows.length === 10 && !ov.all, `${ov.rows.length}`);

  await t.page.getByRole('link', { name: 'Planeación' }).click();
  await t.page.getByRole('link', { name: 'Planear plan de Lengua castellana 1001' }).waitFor();
  check('el tablero muestra cada estado del cuarto periodo', await seen(t.page.getByRole('button', { name: /Devuelto/ })) && await seen(t.page.getByRole('button', { name: /Sin plan/ })));
  await shot(t.page, 'docente');

  // Copiar un plan de otro grupo para 1001: contenido y unidades con las fechas del corte.
  await t.page.getByRole('link', { name: 'Planear plan de Lengua castellana 1001' }).click();
  await t.page.getByRole('button', { name: 'Copiar un plan' }).click();
  const dlg = t.page.getByRole('dialog');
  await dlg.getByRole('radio', { name: /^701 · Cuarto periodo/ }).click();
  check('si la planilla ya tiene actividades, por defecto no se copian', !(await dlg.getByRole('checkbox', { name: /Copiar también las actividades/ }).isChecked()));
  await shot(t.page, 'copiar');
  await dlg.getByRole('button', { name: 'Copiar plan' }).click();
  await toast(t.page, 'Plan copiado');
  let p = await planOf(t, len1001);
  check('el plan copiado queda en borrador con las tres unidades', p.plan.status === 'draft' && p.plan.units.length === 3 && p.plan.competencies?.startsWith('Comprende'));
  check('la planilla conserva sus 5 actividades al 100 %', p.activities.length === 5 && p.weight_total === 100);

  // Una actividad editada desde el plan es la misma de la planilla.
  const first = p.activities[0];
  await t.page.getByRole('button', { name: `Editar ${first.title}` }).click();
  const act = t.page.getByRole('dialog');
  await act.getByLabel('Descripción (opcional)').fill('Lectura en voz alta y preguntas de inferencia.');
  await act.getByRole('combobox', { name: 'Unidad' }).click();
  await t.page.getByRole('option', { name: /^1\. / }).click();
  await act.getByRole('button', { name: 'Guardar' }).click();
  await toast(t.page, 'Actividad actualizada');
  const book = (await t.api('GET', `/gradebook/offerings/${len1001}?assessment_period_id=4`)).body.data;
  p = await planOf(t, len1001);
  check('la actividad del plan es la misma de la planilla', book.assessments.some((a) => a.id === first.id) && p.activities[0].lesson_plan_unit_id === p.plan.units[0].id && p.activities[0].description.startsWith('Lectura'));

  await clearToasts(t.page);
  await t.page.getByRole('button', { name: 'Enviar a revisión' }).click();
  await toast(t.page, 'Plan enviado a coordinación.');
  check('el plan completo se envía a revisión', (await planOf(t, len1001)).plan.status === 'submitted');
  check('en revisión el contenido no se edita', await seen(t.page.getByRole('button', { name: 'Retirar de revisión' })) && !(await t.page.getByRole('button', { name: 'Guardar plan' }).count()));

  // Plan en borrador incompleto: la lista dice qué falta y el envío está bloqueado.
  await t.page.goto(`${BASE}/planeacion/${len901}/4`);
  const pending = t.page.getByRole('list', { name: 'Pendientes del plan' });
  await pending.waitFor();
  check('el borrador muestra lo que falta para enviar', /evidencias de aprendizaje/.test(await pending.innerText()) && await t.page.getByRole('button', { name: 'Enviar a revisión' }).isDisabled());
  await t.page.getByLabel('Evidencias de aprendizaje *').fill('Fichas de lectura, texto escrito con borradores y exposición oral.');
  for (const level of ['Básico', 'Alto', 'Superior']) {
    await t.page.getByLabel(new RegExp(`^${level} \\(`)).fill(`Descripción del desempeño ${level.toLowerCase()} en lectura y escritura.`);
  }
  await t.page.getByRole('button', { name: 'Agregar unidad' }).click();
  await t.page.getByLabel('Nombre de la unidad').last().fill('Repaso y cierre');
  await t.page.getByLabel('Desde').last().fill('2026-12-01');
  await t.page.getByRole('button', { name: 'Guardar plan' }).click();
  check('las fechas fuera del corte se validan antes de guardar', await seen(t.page.getByText('Debe quedar dentro del corte.')));
  await t.page.getByLabel('Desde').last().fill('2026-11-23');
  await t.page.getByRole('button', { name: 'Guardar plan' }).click();
  await toast(t.page, 'Plan guardado.');
  await t.page.getByText('El plan está completo y listo para enviar.').waitFor();
  p = await planOf(t, len901);
  check('al completar y guardar, el plan queda listo para enviar', p.missing.length === 0 && p.plan.units.length === 4, p.missing.join(' | '));
  await clearToasts(t.page);
  await t.page.evaluate(() => window.scrollTo(0, 0));
  await shot(t.page, 'plan');

  // Plan devuelto: se ve la observación de coordinación; se ajusta y se reenvía.
  await t.page.goto(`${BASE}/planeacion/${len601}/4`);
  check('el plan devuelto muestra la observación de coordinación', await seen(t.page.getByText('Precise las evidencias de la unidad 2', { exact: false })));
  await t.page.getByLabel('Evidencias de aprendizaje *').fill('Fichas de lectura; unidad 2: ensayo breve con rúbrica; exposición oral.');
  await t.page.getByRole('button', { name: 'Guardar plan' }).click();
  await toast(t.page, 'Plan guardado.');
  await clearToasts(t.page);
  await t.page.getByRole('button', { name: 'Enviar a revisión' }).click();
  await toast(t.page, 'Plan enviado a coordinación.');
  check('la docente no puede aprobar su propio plan', (await t.api('POST', `/lesson-plans/${(await planOf(t, len601)).plan.id}/review`, { approve: true })).status === 403);

  // Corte cerrado: solo lectura.
  await t.page.goto(`${BASE}/planeacion/${len601}/1`);
  check('en un corte cerrado el plan es de solo lectura', await seen(t.page.getByText('El corte está cerrado', { exact: false })) && !(await t.page.getByRole('button', { name: 'Guardar plan' }).count()));

  // Diario de clase: el tema planeado se sugiere.
  const day = (await t.api('GET', '/my-day?date=2026-11-24')).body.data;
  const cls = day.classes[0];
  const opened = await t.api('POST', '/class-sessions', { schedule_id: cls.schedule_id, date: '2026-11-24' });
  await t.page.goto(`${BASE}/mis-clases/clase/${opened.body.data.id}`);
  const planned = t.page.getByLabel('Tema planeado');
  await planned.waitFor();
  const unitTitle = (await planned.locator('.font-medium').first().innerText()).trim();
  await planned.getByRole('button', { name: 'Usar como tema' }).first().click();
  check('el diario de clase sugiere el tema de la unidad planeada', (await t.page.getByLabel('Tema de la clase').inputValue()) === unitTitle, unitTitle);
  await shot(t.page, 'diario');

  // ── Coordinación ──────────────────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(`${BASE}/planeacion`);
  await c.page.getByRole('button', { name: /En revisión/ }).click();
  await c.page.waitForURL(/estado=submitted/);
  await c.page.getByRole('link', { name: /Revisar plan de/ }).first().waitFor();
  const cov = (await c.api('GET', '/planning?status=submitted')).body.data;
  check('coordinación ve todas las asignaturas y filtra las que esperan revisión', cov.all && cov.rows.length === cov.counts.submitted && cov.counts.submitted >= 23, `${cov.counts.submitted}`);
  await shot(c.page, 'tablero');

  await c.page.goto(`${BASE}/planeacion/${len1001}/4`);
  await c.page.getByRole('button', { name: 'Devolver con observaciones' }).click();
  check('devolver exige una observación', await seen(c.page.getByText('al menos 10 caracteres', { exact: false })));
  await c.page.getByLabel('Observación (obligatoria para devolver)').fill('Ajuste las unidades a los textos del plan lector de grado décimo.');
  await shot(c.page, 'revision');
  await c.page.getByRole('button', { name: 'Devolver con observaciones' }).click();
  await toast(c.page, 'Plan devuelto al docente.');
  check('el plan queda devuelto con la observación', (await planOf(c, len1001)).plan.status === 'returned');
  const notes = (await t.api('GET', '/notifications?per_page=5')).body.data;
  check('la docente recibe el aviso de la devolución', notes.some((n) => n.type === 'plan' && /devuelta: Lengua castellana · 1001/.test(n.title)));

  await c.page.goto(`${BASE}/planeacion/${len601}/4`);
  await c.page.getByRole('button', { name: 'Aprobar' }).click();
  await toast(c.page, 'Plan aprobado.');
  check('coordinación aprueba el plan reenviado', (await planOf(c, len601)).plan.status === 'approved');
  check('coordinación no edita el contenido del plan', (await c.api('PUT', `/lesson-plans/${(await planOf(c, len601)).plan.id}`, { resources: 'x' })).status === 403);

  // Editar un plan aprobado lo devuelve a borrador.
  const edited = await t.api('PUT', `/lesson-plans/${(await planOf(t, len601)).plan.id}`, { resources: 'Biblioteca de aula y guías.' });
  check('si la docente modifica un plan aprobado, vuelve a borrador', edited.body.data.plan.status === 'draft' && edited.body.data.plan.events.at(-1).action === 'reopened');

  // ── Acudiente ─────────────────────────────────────────────────────────
  const g = await session('acudiente@sige.test');
  check('el acudiente no accede a la planeación', (await g.api('GET', '/planning')).status === 403);
  await g.page.goto(`${BASE}/planeacion`);
  check('la ruta muestra acceso no autorizado', await seen(g.page.getByText('Acceso no autorizado')));

  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
