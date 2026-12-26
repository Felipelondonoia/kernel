// Validación en navegador del módulo Mis clases (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const path = require('node:path');
const { chromium } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';
const DAY = '2026-11-26'; // jueves sin asistencia en los datos demo (cuarto corte, abierto)

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok, extra = '') => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ` (${extra})` : '')); };
  const errors = [];
  const shot = (page, name) => page.screenshot({ path: path.join(OUT, `mis-clases-${name}.png`) });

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

  // ── Docente: Mi día ────────────────────────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Mis clases' }).waitFor();
  check('docente ve «Mis clases» y no la vista de coordinación', !(await t.page.getByRole('link', { name: 'Asistencia', exact: true }).count()));
  await t.page.getByRole('link', { name: 'Mis clases' }).click();
  await t.page.getByRole('heading', { name: 'Mi día' }).waitFor();
  const today = (await t.api('GET', '/my-day')).body.data;
  if (today.classes.length === 0) {
    check('sin clases hoy ofrece ir al último día con clases', await t.page.getByRole('button', { name: /^Ir al / }).first().isVisible(), today.previous_class_date);
  }
  check('lista clases sin asistencia pendientes', today.pending.length > 0 && await t.page.getByText('Clases sin asistencia').isVisible(), `${today.pending.length}`);

  await t.page.goto(`${BASE}/mis-clases?fecha=${DAY}`);
  const day = (await t.api('GET', `/my-day?date=${DAY}`)).body.data;
  await t.page.getByRole('button', { name: 'Iniciar clase' }).first().waitFor();
  const cards = await t.page.getByRole('button', { name: /Iniciar clase|Continuar clase|Ver clase/ }).count();
  check('«Mi día» muestra las clases del horario', cards === day.classes.length && cards >= 2, `${cards} clases`);
  await shot(t.page, 'mi-dia');

  // ── Clase 1: asistencia de un toque, frase, diario y tarea ─────────────
  await t.page.getByRole('button', { name: 'Iniciar clase' }).first().click();
  await t.page.waitForURL(/\/mis-clases\/clase\/\d+/);
  const sid = Number(t.page.url().split('/').pop());
  const detail = (await t.api('GET', `/class-sessions/${sid}`)).body.data;
  await t.page.getByRole('button', { name: `${detail.students[0].student.name}: Presente` }).waitFor();
  const allPresent = await t.page.getByRole('button', { name: /: Presente$/ }).count();
  check('todos empiezan presentes', allPresent === detail.students.length, `${allPresent}/${detail.students.length}`);
  for (const i of [1, 4]) await t.page.getByRole('button', { name: `${detail.students[i].student.name}: Presente` }).click();
  check('un toque marca ausente', await t.page.getByText('Ausente: 2').isVisible());

  const target = detail.students[7];
  await t.page.getByRole('textbox', { name: 'Novedad rápida' }).fill(`${target.student.short_name} llegó tarde y sin tarea`);
  await t.page.getByRole('button', { name: 'Aplicar' }).click();
  check('la frase marca tarde y registra la novedad', await toast(t.page, /Tarde · No trajo la tarea/) && await t.page.getByRole('button', { name: `${target.student.name}: Tarde` }).isVisible());

  // Las actividades demo del corte suman 100 %: la pantalla lo advierte y no deja crear la actividad.
  check('advierte que el corte ya suma 100 %', await t.page.getByText(/ya suman 100 %/).isVisible() && await t.page.getByLabel(/Crear la tarea como actividad/).isDisabled());
  // El docente libera 5 % en su planilla (Evaluación de periodo 25 → 20) y vuelve a la clase.
  const gb = (await t.api('GET', `/gradebook/offerings/${detail.offering.id}`)).body.data;
  const evalAct = gb.assessments.find((a) => a.title === 'Evaluación de periodo');
  const upd = await t.api('PUT', `/assessments/${evalAct.id}`, { title: evalAct.title, category: evalAct.category, weight: 20, due_date: evalAct.due_date });
  check('el docente ajusta un porcentaje de su planilla', upd.status === 200, `${upd.status}`);
  await t.page.reload();
  await t.page.getByText('Disponible en el corte: 5 %.').waitFor();
  for (const i of [1, 4]) await t.page.getByRole('button', { name: `${detail.students[i].student.name}: Presente` }).click();
  await t.page.getByRole('textbox', { name: 'Novedad rápida' }).fill(`${target.student.short_name} llegó tarde`);
  await t.page.getByRole('button', { name: 'Aplicar' }).click();
  await t.page.getByRole('button', { name: `${target.student.name}: Tarde` }).waitFor();
  await t.page.fill('#j-topic', 'Fracciones equivalentes');
  await t.page.fill('#j-diary', 'Trabajo en parejas con material concreto; el grupo avanzó bien.');
  await t.page.fill('#j-homework', 'Ejercicios 1 a 10 de la guía');
  await t.page.fill('#j-due', '2026-11-27');
  await t.page.getByLabel(/Crear la tarea como actividad/).click();
  await t.page.fill('#j-weight', '5');
  await t.page.getByRole('button', { name: 'Guardar diario' }).click();
  const journalOk = await toast(t.page, /actividad creada en la planilla/).catch(() => false);
  await t.page.getByRole('button', { name: /Guardar asistencia/ }).click();
  check('asistencia guardada', await toast(t.page, /Asistencia registrada/));
  const after = (await t.api('GET', `/class-sessions/${sid}`)).body.data;
  const st = (s) => after.students.filter((x) => x.status === s).length;
  check('servidor: 2 ausentes, 1 tarde, resto presente', st('absent') === 2 && st('late') === 1 && st('present') === after.students.length - 3);
  check('servidor: novedad «sin tarea» del estudiante', after.students[7].notes.some((n) => n.type === 'sin_tarea'));
  check('la tarea llega a la planilla como actividad', journalOk && after.assessment?.weight === 5 && after.topic === 'Fracciones equivalentes', after.assessment?.title);
  await t.page.reload();
  await t.page.getByText('Asistencia tomada').first().waitFor();
  await shot(t.page, 'clase');

  // ── Clase 2: sin conexión ──────────────────────────────────────────────
  await t.page.goto(`${BASE}/mis-clases?fecha=${DAY}`);
  await t.page.getByRole('button', { name: 'Iniciar clase' }).first().click();
  await t.page.waitForURL(/\/mis-clases\/clase\/\d+/);
  const sid2 = Number(t.page.url().split('/').pop());
  const d2 = (await t.api('GET', `/class-sessions/${sid2}`)).body.data;
  await t.page.getByRole('button', { name: `${d2.students[2].student.name}: Presente` }).waitFor();
  await t.ctx.setOffline(true);
  await t.page.getByRole('button', { name: `${d2.students[2].student.name}: Presente` }).click();
  await t.page.getByRole('button', { name: /Guardar asistencia/ }).click();
  check('sin conexión la asistencia queda en el dispositivo', await toast(t.page, /quedó guardada en este dispositivo/) && await t.page.getByText(/Hay 1 registro guardado/).isVisible());
  await shot(t.page, 'sin-conexion');
  await t.ctx.setOffline(false);
  check('al volver la red se sincroniza sola', await toast(t.page, /Se sincronizó 1 registro/));
  const synced = (await t.api('GET', `/class-sessions/${sid2}`)).body.data;
  check('servidor recibió la asistencia sincronizada', !!synced.attendance_taken_at && synced.students[2].status === 'absent');

  // ── Reglas: fecha futura y corte cerrado ───────────────────────────────
  const anySchedule = day.classes[0].schedule_id;
  const future = await t.api('POST', '/class-sessions', { schedule_id: anySchedule, date: '2027-02-04' });
  check('no se abre una clase futura o fuera del horario', [403, 422].includes(future.status), `${future.status}`);
  const closedDay = (await t.api('GET', '/my-day?date=2026-08-13')).body.data; // jueves del tercer corte (cerrado)
  const closed = closedDay.classes[0];
  check('corte cerrado: el docente no registra', closed && closed.can_record === false && /cerrado/.test(closed.blocked_reason), closed?.blocked_reason);
  await t.ctx.close();

  // ── Coordinación: vista del día y corrección con motivo ────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.getByRole('link', { name: 'Asistencia', exact: true }).click();
  await c.page.getByRole('heading', { name: 'Asistencia' }).waitFor();
  await c.page.goto(`${BASE}/asistencia?fecha=${DAY}`);
  const ov = (await c.api('GET', `/attendance/overview?date=${DAY}`)).body.data;
  await c.page.getByText('Tomada').first().waitFor();
  check('coordinación ve todas las clases del día', (await c.page.locator('tbody tr').count()) === ov.totals.classes && ov.totals.taken === 2, `${ov.totals.taken}/${ov.totals.classes} tomadas`);
  await shot(c.page, 'asistencia-coordinacion');

  await c.page.getByRole('link', { name: after.offering.subject.name }).first().click();
  await c.page.waitForURL(/\/mis-clases\/clase\/\d+/);
  await c.page.getByText(/Modo corrección de coordinación/).waitFor();
  const csid = Number(c.page.url().split('/').pop());
  const cd = (await c.api('GET', `/class-sessions/${csid}`)).body.data;
  const absentOne = cd.students.find((x) => x.status === 'absent');
  await c.page.getByRole('button', { name: `${absentOne.student.name}: Ausente` }).click(); // → tarde
  await c.page.getByRole('button', { name: `${absentOne.student.name}: Tarde` }).click(); // → excusado
  await c.page.getByRole('button', { name: /Guardar cambios/ }).click();
  check('la corrección exige motivo', await toast(c.page, /motivo de la corrección/));
  await c.page.fill('#reason', 'El acudiente presentó la excusa médica al día siguiente.');
  await c.page.getByRole('button', { name: /Guardar cambios/ }).click();
  check('coordinación corrige con motivo', await toast(c.page, /Asistencia actualizada/));

  await c.page.goto(`${BASE}/estudiantes/${absentOne.student.id}?tab=asistencia`);
  await c.page.getByText('Por asignatura').waitFor();
  check('ficha: pestaña Asistencia con el resumen', await c.page.getByText('Ausencias y llegadas tarde').isVisible() && await c.page.getByText('Excusado').first().isVisible());
  await shot(c.page, 'ficha-asistencia');
  await c.ctx.close();

  // ── Rectoría: la corrección quedó en la auditoría con su motivo ─────────
  const r = await session('rectoria@sige.test');
  const audit = (await r.api('GET', '/audit-logs?filter[event]=attendance.corrected')).body;
  check('la corrección queda en la auditoría', (audit?.data ?? []).length === 1, JSON.stringify(audit?.data?.[0]?.new_values?.reason ?? audit?.message));
  await r.ctx.close();

  // ── Acudiente: ve la asistencia de su hijo ─────────────────────────────
  const g = await session('acudiente@sige.test');
  const kids = (await g.api('GET', '/students')).body.data;
  const ga = await g.api('GET', `/students/${kids[0].id}/attendance`);
  await g.page.goto(`${BASE}/estudiantes/${kids[0].id}?tab=asistencia`);
  await g.page.getByText('Por asignatura').waitFor();
  check('acudiente ve la asistencia de su hijo', ga.status === 200 && ga.body.data.totals.sessions > 0, `${ga.body.data?.totals.sessions} registros`);
  const otherId = Math.max(...kids.map((k) => k.id)) + 5;
  const foreign = (await g.api('GET', `/students/${otherId}/attendance`)).status;
  check('acudiente no ve la asistencia de otros', foreign === 403, `${foreign}`);
  await g.ctx.close();

  // ── Celular: Mi día y clase ────────────────────────────────────────────
  const m = await session('docente@sige.test', { width: 390, height: 844 });
  await m.page.goto(`${BASE}/mis-clases/clase/${sid}`);
  await m.page.getByText('Asistencia tomada').first().waitFor();
  await m.page.screenshot({ path: path.join(OUT, 'mis-clases-celular.png') });
  await m.ctx.close();

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
