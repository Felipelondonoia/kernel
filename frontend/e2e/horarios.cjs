// Validación en navegador de la programación académica (horarios, conflictos, excepciones, disponibilidad).
// Requiere backend y frontend activos y base recién sembrada.
const path = require('node:path');
const { chromium, devices } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';
const toMin = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok) => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name); };
  const login = async (page, email) => {
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.getByRole('heading', { name: /Hola/ }).waitFor();
  };
  const api = (page, url) => page.request.get(BASE + '/api/v1' + url, { headers: { Accept: 'application/json', Referer: BASE + '/' } }).then((r) => r.json());

  // --- Coordinación ---
  let ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  let page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(e.message));
  await login(page, 'coordinacion@sige.test');
  await page.getByText('Asignaturas con horario incompleto').waitFor();
  check('dashboard: indicador de horario incompleto', true);

  await page.getByRole('link', { name: 'Horarios' }).click();
  await page.getByText(/Grupo 601/).first().waitFor();
  const blocks601 = await page.locator('[data-slot="schedule-block"]').count();
  check('horario del grupo 601 con 25 clases a escala', blocks601 === 25);
  check('intensidad completa (25 de 25)', await page.getByText('25 de 25 horas clase programadas').isVisible());
  await page.screenshot({ path: `${OUT}/21-horario-grupo.png` });

  // Mover una clase a la franja de otra materia del mismo grupo → conflicto duro (grupo).
  const g601 = await api(page, '/groups?search=601');
  const sched = await api(page, `/schedules?view=group&id=${g601.data[0].id}`);
  const [a, b] = [sched.data[0], sched.data.find((x) => x.weekday === sched.data[0].weekday && x.start_time !== sched.data[0].start_time)];
  await page.locator(`[data-slot="schedule-block"][aria-label^="${a.subject.name}, "]`).first().click();
  let dialog = page.getByRole('dialog');
  await dialog.locator('#start').fill(b.start_time);
  await dialog.getByText('Grupo ocupado').waitFor();
  check('mover a una franja ocupada muestra conflicto duro y bloquea', await dialog.getByRole('button', { name: 'Guardar' }).isDisabled() && !(await dialog.getByText('Autorizar excepción').isVisible()));
  await page.screenshot({ path: `${OUT}/22-conflicto-grupo.png` });
  await page.keyboard.press('Escape');

  // Excepción autorizada: cambiar el aula de una clase de 601 al polideportivo cuando está ocupado.
  const rooms = await api(page, '/classrooms');
  const poli = rooms.data.find((r) => r.code === 'POLI');
  const poliSched = await api(page, `/schedules?view=classroom&id=${poli.id}`);
  const target = sched.data.find((s) => s.subject.code !== 'EFI' && poliSched.data.some((p) => p.weekday === s.weekday && toMin(p.start_time) < toMin(s.end_time) && toMin(p.end_time) > toMin(s.start_time) && p.group.code !== '601'));
  await page.locator(`[data-slot="schedule-block"][aria-label^="${target.subject.name}, "][aria-label*=" de ${target.start_time} a "]`).first().click();
  dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox', { name: 'Aula' }).click();
  await page.getByRole('option', { name: /Polideportivo/ }).click();
  await dialog.getByText('Aula ocupada').waitFor();
  const saveBtn = dialog.getByRole('button', { name: 'Guardar' });
  const disabledBefore = await saveBtn.isDisabled();
  await dialog.getByRole('checkbox', { name: /Autorizar excepción/ }).click();
  await dialog.locator('#override_reason').fill('Actividad conjunta de integración en el polideportivo');
  await page.screenshot({ path: `${OUT}/23-excepcion-aula.png` });
  await saveBtn.click();
  await page.getByText('Clase actualizada').waitFor();
  const after = await api(page, `/schedules?view=group&id=${g601.data[0].id}`);
  const saved = after.data.find((s) => s.id === target.id);
  check('conflicto de aula requiere autorización con motivo y queda marcado', disabledBefore && saved.is_override && saved.classroom.code === 'POLI');

  // Retirar una clase y volverla a programar en el espacio libre.
  const victim = after.data.find((s) => s.subject.code === 'ETI') ?? after.data[1];
  await page.locator(`[data-slot="schedule-block"][aria-label^="${victim.subject.name}, "][aria-label*=" de ${victim.start_time} a "]`).first().click();
  dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: /Retirar del horario/ }).click();
  await dialog.getByRole('button', { name: /Confirmar retiro/ }).click();
  await page.getByText('Clase retirada del horario').waitFor();
  await page.getByText('24 de 25 horas clase programadas').waitFor();
  check('al retirar una clase la intensidad muestra lo pendiente', true);
  await page.getByRole('button', { name: new RegExp(`^${victim.subject.name}$`) }).click();
  dialog = page.getByRole('dialog');
  await dialog.getByRole('combobox', { name: 'Día' }).click();
  await page.getByRole('option', { name: ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'][victim.weekday], exact: true }).click();
  await dialog.locator('#start').fill(victim.start_time);
  await dialog.getByText('Sin conflictos').waitFor();
  await dialog.getByRole('button', { name: 'Programar' }).click();
  await page.getByText('Clase programada').waitFor();
  await page.getByText('25 de 25 horas clase programadas').waitFor();
  check('programar desde la intensidad pendiente sin conflictos', true);

  // Vista por docente con disponibilidad (docente de hora cátedra: no trabaja viernes).
  await page.getByRole('tab', { name: /Docente/ }).click();
  await page.getByRole('combobox', { name: 'Seleccionar' }).click();
  await page.getByRole('option', { name: /Lucía Montoya/ }).click();
  await page.getByText('Las franjas rayadas están fuera de la disponibilidad del docente.').waitFor();
  const fridayBlocks = await page.locator('[data-slot="schedule-block"][aria-label*="Viernes"]').count();
  check('vista docente: franjas no disponibles sombreadas y sin clases el viernes', fridayBlocks === 0);
  await page.screenshot({ path: `${OUT}/24-horario-docente.png` });

  await page.getByRole('tab', { name: /Aula/ }).click();
  await page.getByRole('combobox', { name: 'Seleccionar' }).click();
  await page.getByRole('option', { name: /Polideportivo/ }).click();
  await page.getByText(/^Polideportivo · Sede Principal · Año lectivo/).waitFor();
  await page.waitForFunction(() => !document.querySelector('[aria-busy="true"]'));
  check('vista por aula incluye la excepción autorizada', await page.locator('[data-slot="schedule-block"][data-override]').count() >= 1);
  await page.screenshot({ path: `${OUT}/25-horario-aula.png` });
  check('sin errores de JavaScript', errors.length === 0);
  if (errors.length) console.log(errors);
  await ctx.close();

  // --- Administración: disponibilidad que deja clases por fuera ---
  ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  page = await ctx.newPage();
  await login(page, 'admin@sige.test');
  const camilo = (await api(page, '/teachers?search=Camilo')).data[0];
  await page.goto(`${BASE}/docentes/${camilo.id}`);
  await page.getByRole('button', { name: 'Editar disponibilidad' }).click();
  await page.getByRole('button', { name: 'Guardar' }).last().click();
  await page.getByText('Clases fuera de la disponibilidad').waitFor();
  check('disponibilidad restringida avisa qué clases quedan por fuera', (await page.getByText(/Inglés · \d+ · /).count()) > 0);
  await page.screenshot({ path: `${OUT}/26-disponibilidad.png` });
  await ctx.close();

  // --- Docente en teléfono ---
  ctx = await browser.newContext({ ...devices['Pixel 7'] });
  page = await ctx.newPage();
  await login(page, 'docente@sige.test');
  await page.goto(BASE + '/mi-horario');
  await page.getByRole('heading', { name: 'Mi horario' }).waitFor();
  await page.locator('[data-slot="schedule-block"]').first().waitFor();
  check('docente ve su horario sin opción de editar', !(await page.getByRole('button', { name: /Programar clase/ }).isVisible()));
  const forbidden = await page.request.get(`${BASE}/api/v1/schedules?view=group&id=${g601.data[0].id}`, { headers: { Accept: 'application/json', Referer: BASE + '/' } });
  check('docente no consulta horarios de grupos (403)', forbidden.status() === 403);
  check('sin scroll horizontal de la página en móvil', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  await page.screenshot({ path: `${OUT}/27-mi-horario-movil.png` });
  await ctx.close();

  await browser.close();
  const failed = results.filter((r) => !r[1]).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones correctas`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
