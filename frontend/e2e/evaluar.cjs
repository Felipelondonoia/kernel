// Validación en navegador del módulo Evaluar (datos ficticios del seeder demo).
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `evaluar-${name}.png`), fullPage });
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);

  const session = async (email, opts = {}) => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO', ...opts });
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

  // ── Estudiante: entrega y prueba en línea ─────────────────────────────
  const s = await session('estudiante@sige.test');
  const mine = (await s.api('GET', '/my-activities')).body.data;
  const studentName = mine.student.name;
  const auto = mine.activities.find((a) => a.title === 'Autoevaluación');
  const exam = mine.activities.find((a) => a.title === 'Evaluación de periodo');
  check('el estudiante tiene la entrega (vencida, aún la puede enviar) y la prueba por hacer', ['pending', 'overdue'].includes(auto?.status) && exam?.status === 'available', `${auto?.status}/${exam?.status}`);
  await s.page.getByRole('link', { name: 'Mis actividades' }).click();
  check('«Mis actividades» lista lo pendiente primero', await seen(s.page.getByRole('region', { name: 'Por hacer' }).getByText('Autoevaluación')));
  await shot(s.page, 'estudiante-lista');

  await s.page.getByRole('link', { name: /Autoevaluación/ }).first().click();
  await s.page.getByLabel('Su respuesta').fill('Este periodo mejoré mi lectura en voz alta y cumplí con las tareas. Debo organizar mejor el tiempo para los talleres.');
  const pdf = path.join(os.tmpdir(), 'autoevaluacion-demo.pdf');
  fs.writeFileSync(pdf, '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n');
  await s.page.locator('#file').setInputFiles(pdf);
  await s.page.getByRole('button', { name: 'Enviar entrega' }).click();
  await toast(s.page, 'Entrega enviada');
  let mineAuto = (await s.api('GET', `/my-activities/${auto.id}`)).body.data;
  check('la entrega queda registrada con el archivo', mineAuto.submission?.file?.name === 'autoevaluacion-demo.pdf' && !!mineAuto.submission.body);
  await shot(s.page, 'estudiante-entrega');

  await s.page.goto(`${BASE}/mis-actividades/${exam.id}`);
  await s.page.getByRole('button', { name: 'Iniciar prueba' }).click();
  check('al iniciar aparece el cronómetro', await seen(s.page.getByRole('timer')));
  const att = (await s.api('GET', `/my-activities/${exam.id}`)).body.data.attempt;
  const order = att.questions.map((q) => q.id).join(',');
  for (const [i, q] of att.questions.entries()) {
    const card = s.page.locator('ol > li').nth(i);
    if (q.type === 'single') await card.getByRole('radio').first().check();
    else if (q.type === 'true_false') await card.getByRole('radio', { name: 'Verdadero' }).check();
    else await card.getByRole('textbox').fill(q.prompt.includes('sinónimo') ? 'Contento' : 'El narrador');
  }
  check('cuenta las preguntas respondidas', await seen(s.page.getByText(`${att.questions.length} de ${att.questions.length} respondidas`)));
  await shot(s.page, 'estudiante-prueba');
  await s.page.getByRole('button', { name: /Enviar prueba/ }).click();
  await s.page.getByRole('alertdialog').getByRole('button', { name: 'Enviar' }).click();
  await toast(s.page, 'Prueba enviada');
  const done = (await s.api('GET', `/my-activities/${exam.id}`)).body.data;
  check('la prueba se califica sola y muestra el resultado', done.state === 'submitted' && done.attempt.score !== null && await seen(s.page.getByRole('list', { name: 'Revisión de respuestas' })), `nota ${done.attempt.score}`);
  check('las respuestas cortas sin tildes ni mayúsculas cuentan', done.attempt.questions.filter((q) => q.type === 'short').every((q) => q.earned === q.points));
  await s.page.evaluate(() => window.scrollTo(0, 0)); await shot(s.page, 'estudiante-resultado');
  // Otro estudiante del grupo recibe la prueba en otro orden.
  const s2 = await session('estudiante.2@sige.test').catch(() => null);
  if (s2) {
    const other = (await s2.api('POST', `/my-activities/${exam.id}/quiz/start`)).body?.data?.attempt;
    check('cada estudiante recibe su propia variante', !!other && other.questions.map((q) => q.id).join(',') !== order);
    await s2.ctx.close();
  }
  check('el estudiante no entra a la evaluación del docente', (await s.api('GET', '/evaluation/inbox')).status === 403);
  // Vista en celular.
  const m = await session('estudiante@sige.test', { ...devices['iPhone 13'] });
  await m.page.goto(`${BASE}/mis-actividades`);
  await m.page.getByText('Enviadas y cerradas').waitFor();
  await shot(m.page, 'estudiante-celular');
  await m.ctx.close();

  // ── Docente: bandeja, revisión con rúbrica y ajuste de la prueba ──────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Evaluación' }).click();
  check('la bandeja muestra lo pendiente por revisar', await seen(t.page.getByRole('table', { name: 'Actividades en línea' }).getByText('Autoevaluación')));
  await shot(t.page, 'docente-bandeja');

  const head = (await t.api('GET', `/evaluation/assessments/${auto.id}`)).body.data;
  const off = head.offering.id;
  await t.page.goto(`${BASE}/calificaciones/${off}/actividad/${auto.id}`);
  await t.page.getByRole('button', { name: `Revisar entrega de ${studentName}` }).click();
  const rev = t.page.getByRole('dialog');
  check('la revisión muestra el texto y el archivo', await seen(rev.getByLabel('Respuesta del estudiante')) && await seen(rev.getByRole('button', { name: /autoevaluacion-demo\.pdf/ })));
  const sheet = (await t.api('GET', `/evaluation/assessments/${auto.id}/rubric`)).body.data;
  for (const [i, c] of sheet.rubric.criteria.entries()) await rev.getByRole('button', { name: `${c.title}: ${sheet.rubric.levels[i === 0 ? 3 : 2].name}` }).click();
  await rev.getByLabel('Retroalimentación para el estudiante').fill('Buena reflexión. Propón una meta concreta para el próximo periodo.');
  await shot(t.page, 'docente-revision');
  await rev.getByRole('button', { name: 'Guardar', exact: true }).click();
  await toast(t.page, 'revisada');
  const inbox = (await t.api('GET', `/evaluation/assessments/${auto.id}/submissions`)).body.data;
  const mineRow = inbox.students.find((x) => x.name === studentName);
  check('la entrega fuera de plazo queda marcada como tarde', mineRow.submission?.is_late === true);
  check('la entrega queda revisada con la nota de la rúbrica', mineRow.status === 'reviewed' && mineRow.score !== null, `nota ${mineRow.score}`);
  const book = (await t.api('GET', `/gradebook/offerings/${off}?assessment_period_id=${head.assessment_period.id}`)).body.data;
  check('la nota quedó en la planilla', book.students.some((r) => r.grades[auto.id]?.score === mineRow.score));
  mineAuto = (await s.api('GET', `/my-activities/${auto.id}`)).body.data;
  check('el estudiante ve la retroalimentación', mineAuto.submission.feedback?.startsWith('Buena reflexión'));
  await s.page.goto(`${BASE}/mis-actividades/${auto.id}`);
  await s.page.getByText('Retroalimentación del docente').waitFor();
  await shot(s.page, 'estudiante-retroalimentacion');

  await t.page.goto(`${BASE}/calificaciones/${off}/actividad/${auto.id}?vista=rubrica`);
  await t.page.getByRole('table', { name: 'Calificación con rúbrica' }).waitFor();
  await shot(t.page, 'docente-rubrica', true);

  // Prueba de 701: hay respuestas cortas por revisar.
  const quiz701 = (await t.api('GET', '/evaluation/inbox')).body.data.activities.find((a) => a.kind === 'quiz' && a.group === '701');
  await t.page.goto(`${BASE}/calificaciones/${quiz701.offering_id}/actividad/${quiz701.id}?vista=prueba`);
  const pending = t.page.getByRole('row').filter({ hasText: 'Revisar respuesta corta' }).first();
  check('la prueba marca a quién revisar la respuesta corta', await seen(pending));
  await shot(t.page, 'docente-prueba');
  await pending.getByRole('button', { name: /Ver respuestas/ }).click();
  const ad = t.page.getByRole('dialog');
  await ad.getByText('Respuesta:').first().waitFor();
  const before = (await t.api('GET', `/evaluation/assessments/${quiz701.id}/quiz`)).body.data.students.find((x) => x.attempt?.pending_review).attempt;
  const detail = (await t.api('GET', `/evaluation/quiz-attempts/${before.id}`)).body.data;
  const wrongShort = detail.questions.find((q) => q.type === 'short' && q.earned < q.points);
  await ad.locator(`#pts-${wrongShort.id}`).fill(String(wrongShort.points));
  await shot(t.page, 'docente-ajuste');
  await ad.getByRole('button', { name: 'Guardar ajuste' }).click();
  await toast(t.page, 'Puntos ajustados');
  const after = (await t.api('GET', `/evaluation/quiz-attempts/${before.id}`)).body.data;
  check('el ajuste sube la nota del intento', after.score > before.score, `${before.score} → ${after.score}`);

  // Editor de la prueba: no permite cambiar preguntas si ya hay intentos.
  await t.page.goto(`${BASE}/calificaciones/${quiz701.offering_id}/actividad/${quiz701.id}?vista=prueba`);
  await t.page.getByRole('button', { name: 'Editar' }).click();
  check('con intentos, las preguntas quedan bloqueadas', await seen(t.page.getByText('las preguntas no se pueden cambiar')));
  await t.page.getByRole('button', { name: 'Cancelar' }).click();

  // Recuperaciones del corte 3.
  await t.page.goto(`${BASE}/evaluacion?vista=recuperaciones`);
  const pendingRec = t.page.getByRole('button', { name: /^Calificar recuperación de / }).first();
  await pendingRec.waitFor();
  const recName = (await pendingRec.getAttribute('aria-label')).replace('Calificar recuperación de ', '');
  await shot(t.page, 'recuperaciones');
  await pendingRec.click();
  const rd = t.page.getByRole('dialog');
  await rd.getByLabel('Nota de la recuperación').fill('4.6');
  check('muestra la nota resultante con el tope', await seen(rd.getByText(/tope institucional/)));
  await shot(t.page, 'recuperacion-calificar');
  await rd.getByRole('button', { name: /Guardar nota/ }).click();
  await toast(t.page, 'Recuperación calificada');
  const recs = (await t.api('GET', '/recoveries?status=graded&search=' + encodeURIComponent(recName))).body.data;
  const graded = recs.rows.find((r) => r.student === recName && r.recovery?.score === 4.6);
  check('la nota del corte queda en el tope (3,0)', graded?.recovery.result_score === 3, `${graded?.recovery.result_score}`);
  const assignBtn = t.page.getByRole('button', { name: /^Asignar recuperación a / }).first();
  if (await seen(assignBtn)) {
    await assignBtn.click();
    await t.page.getByRole('dialog').getByLabel('Actividad de apoyo').fill('Taller de comprensión lectora con sustentación oral.');
    await t.page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
    check('el docente asigna una recuperación', await toast(t.page, 'Recuperación asignada'));
  }
  check('el docente no entra a «Mis actividades»', (await t.api('GET', '/my-activities')).status === 403);

  // ── Coordinación: regla institucional, homologaciones ────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.getByRole('link', { name: 'Evaluación' }).click();
  await c.page.getByRole('tab', { name: 'Recuperaciones' }).waitFor();
  check('coordinación ve las recuperaciones de todos los docentes', (await c.api('GET', '/recoveries')).body.data.all === true);
  await c.page.getByRole('button', { name: 'Cambiar la regla de recuperación' }).click();
  await c.page.getByRole('textbox', { name: 'Tope' }).fill('3.5');
  await c.page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
  await toast(c.page, 'Regla de recuperación actualizada');
  check('coordinación cambia el tope de la recuperación', (await c.api('GET', '/recoveries')).body.data.rule.recovery_cap === 3.5);
  await shot(c.page, 'coordinacion-recuperaciones');
  await c.api('PUT', '/recoveries/rule', { recovery_cap: 3 });

  await c.page.getByRole('tab', { name: 'Homologaciones' }).click();
  const homLink = c.page.getByRole('table', { name: 'Homologaciones' }).getByRole('link').first();
  check('lista el estudiante trasladado con su soporte', await seen(c.page.getByText('Certificado de calificaciones No. 2026-0418')));
  await shot(c.page, 'homologaciones');
  await homLink.click();
  await c.page.getByRole('table', { name: 'Notas homologadas' }).waitFor();
  const homId = Number(c.page.url().split('/').pop());
  const hom = (await c.api('GET', `/homologations/students/${homId}`)).body.data;
  check('la matriz trae las notas del corte 1', hom.subjects.filter((x) => Object.keys(x.scores).length).length === 10 && hom.can_edit);
  await shot(c.page, 'homologacion-estudiante', true);
  const rec = (await c.api('GET', `/students/${homId}/grades`)).body.data.report;
  check('la ficha del estudiante usa la nota homologada', rec.subjects.some((x) => x.periods.some((p) => p.override?.kind === 'homologation')));
  await c.page.goto(`${BASE}/estudiantes/${homId}?tab=notas`);
  check('la ficha marca las notas homologadas', await seen(c.page.getByLabel(/^Homologada/)));

  // ── Secretaría y acudiente ───────────────────────────────────────────
  const sec = await session('secretaria@sige.test');
  check('secretaría puede registrar homologaciones', (await sec.api('GET', `/homologations/students/${homId}`)).body.data.can_edit === true);
  check('secretaría no califica recuperaciones', (await sec.api('GET', '/recoveries')).body.data.rows.every((r) => !r.can_edit));
  const g = await session('acudiente@sige.test');
  check('el acudiente no ve el menú de evaluación', !(await g.page.getByRole('link', { name: 'Evaluación' }).count()) && !(await g.page.getByRole('link', { name: 'Mis actividades' }).count()));

  check('sin errores de JavaScript en las páginas', errors.length === 0, errors.slice(0, 3).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok);
  console.log(`\n${results.length - failed.length}/${results.length} verificaciones correctas`);
  process.exit(failed.length ? 1 : 0);
})();
