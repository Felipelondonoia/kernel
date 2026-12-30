// Validación en navegador del Reservas y préstamos (datos ficticios del seeder demo).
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `prestamos-${name}.png`), fullPage });
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);

  const session = async (email) => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO', acceptDownloads: true });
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

  // Próximo día hábil (lunes a sábado) en Bogotá.
  const day = (offset) => {
    const d = new Date(new Date().toLocaleString('en-US', { timeZone: 'America/Bogota' }));
    for (let n = 0; n < offset;) { d.setDate(d.getDate() + 1); if (d.getDay() !== 0) n++; }
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  };
  const next = day(1);

  // ── Docente ───────────────────────────────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Reservas y préstamos' }).click();
  const mine = t.page.getByRole('list', { name: 'Próximas reservas' });
  check('el docente ve sus próximas reservas', await seen(mine.getByText('VB-01')) && await seen(mine.getByText('Auditorio')));
  check('el docente no ve inventario ni entregas', !(await t.page.getByRole('tab', { name: /Inventario|Entregas/ }).count()));
  await t.page.fill('#bk-date', next);
  await t.page.fill('#bk-start', '07:25'); await t.page.fill('#bk-end', '09:15');
  const audit = t.page.getByRole('button', { name: /Auditorio/ });
  check('el auditorio ya reservado aparece ocupado', await seen(audit) && await audit.isDisabled() && /Reservada por/.test(await audit.innerText()));
  check('el video beam y el parlante reservados aparecen ocupados', await t.page.getByRole('checkbox', { name: 'VB-02 Video beam Epson PowerLite' }).isDisabled() && await t.page.getByRole('checkbox', { name: 'PAR-01 Parlante portátil JBL' }).isDisabled());
  check('el equipo en mantenimiento no se puede elegir', await t.page.getByRole('checkbox', { name: 'PC-06 Portátil HP 240' }).isDisabled());
  await t.page.getByRole('checkbox', { name: 'VB-04 Video beam BenQ MS560' }).check();
  await t.page.getByRole('button', { name: /Sala de sistemas/ }).click();
  await t.page.fill('#bk-purpose', 'Taller de búsqueda de información');
  await shot(t.page, 'reservar');
  await t.page.getByRole('button', { name: 'Reservar' }).click();
  check('confirma la reserva de sala y equipo', await toast(t.page, /Reserva confirmada/));
  check('la nueva reserva aparece en Mis reservas', await seen(mine.getByRole('listitem').filter({ hasText: 'VB-04' }).filter({ hasText: 'Sala de sistemas' })));

  // Otro docente intenta lo mismo: el servidor lo impide.
  const o = await session('docente.2@sige.test');
  const clash = await o.api('POST', '/loans/bookings', { date: next, start_time: '08:00', end_time: '09:00', item_ids: [], classroom_id: null });
  check('pide sala o equipo', clash.status === 422);
  const vb4 = (await o.api('GET', `/loans/availability?date=${next}&start_time=08:00&end_time=09:00`)).body.data.items.find((i) => i.code === 'VB-04');
  const clash2 = await o.api('POST', '/loans/bookings', { date: next, start_time: '08:00', end_time: '09:00', item_ids: [vb4.id] });
  check('no permite reservar un equipo ya reservado en esa franja', clash2.status === 422 && /VB-04 .*ya está reservado por/.test(clash2.body.message));
  const later = await o.api('POST', '/loans/bookings', { date: next, start_time: '09:15', end_time: '10:00', item_ids: [vb4.id] });
  check('sí permite reservarlo justo después', later.status === 201);

  // Agenda del día siguiente.
  await t.page.getByRole('tab', { name: 'Agenda' }).click();
  await t.page.getByRole('button', { name: 'Día siguiente' }).click();
  const sis = t.page.getByRole('list', { name: 'Agenda de Sala de sistemas' });
  check('la agenda muestra las reservas de la sala', await seen(sis.getByText('Taller de búsqueda de información')) && await seen(sis.getByText('Práctica de funciones con GeoGebra')));
  await shot(t.page, 'agenda');

  // Cancelar.
  await t.page.getByRole('tab', { name: 'Reservar' }).click();
  const row = mine.getByRole('listitem').filter({ hasText: 'VB-04' });
  await row.getByRole('button', { name: /Cancelar reserva/ }).click();
  check('el docente cancela su reserva', await toast(t.page, /Reserva cancelada/) && await row.count() === 0);

  // ── Administración ────────────────────────────────────────────────────
  const a = await session('administrativo@sige.test');
  await a.page.goto(`${BASE}/reservas?vista=prestamos`);
  const overdue = a.page.getByRole('list', { name: 'Vencidos' });
  check('ve los equipos vencidos', await seen(overdue.getByText('VB-03')) && await seen(overdue.getByText('Vencido')));
  const toDeliver = a.page.getByRole('list', { name: 'Por entregar hoy' });
  check('ve las entregas de hoy', await seen(toDeliver.getByRole('listitem').filter({ hasText: 'VB-01' })));
  await shot(a.page, 'entregas');
  await toDeliver.getByRole('listitem').filter({ hasText: 'VB-01' }).getByRole('button', { name: 'Entregar' }).click();
  check('entrega el video beam', await toast(a.page, /Entregado a Paula/));
  check('pasa a la lista de prestados', await seen(a.page.getByRole('list', { name: 'Prestados' }).getByText('VB-01')));
  await overdue.getByRole('listitem').filter({ hasText: 'VB-03' }).getByRole('button', { name: 'Recibir' }).click();
  await a.page.getByLabel(/Con novedad/).check();
  await a.page.getByRole('button', { name: 'Registrar devolución' }).click();
  check('exige describir la novedad', await seen(a.page.getByRole('dialog').getByRole('alert').filter({ hasText: 'Describa la novedad' })));
  await a.page.getByLabel('Novedad', { exact: true }).fill('El control remoto llegó sin pilas.');
  await shot(a.page, 'devolucion');
  await a.page.getByRole('button', { name: 'Registrar devolución' }).click();
  check('registra la devolución con novedad', await toast(a.page, /Devolución registrada/) && await seen(a.page.getByRole('list', { name: 'Devueltos hoy' }).getByText(/sin pilas/)));
  const d6 = await session('docente.6@sige.test');
  check('quien devolvió recibe el aviso de la novedad', (await d6.api('GET', '/notifications')).body?.data?.some?.((n) => n.title === 'Novedad en la devolución'));

  // Inventario.
  await a.page.getByRole('tab', { name: 'Inventario' }).click();
  const vb1 = a.page.getByRole('row').filter({ hasText: 'VB-01' });
  check('el inventario muestra quién tiene el equipo', await seen(vb1.getByText(/Prestado · Paula/)));
  check('y lo que está en mantenimiento', await seen(a.page.getByRole('row').filter({ hasText: 'CAM-01' }).getByText('En mantenimiento')));
  await a.page.getByRole('button', { name: 'Agregar equipo' }).click();
  await a.page.fill('#it-code', 'vb-05'); await a.page.fill('#it-name', 'Video beam Epson EB-X51');
  await a.page.getByRole('button', { name: 'Guardar' }).click();
  check('agrega un equipo al inventario', await toast(a.page, /Equipo agregado/) && await seen(a.page.getByRole('row').filter({ hasText: 'VB-05' })));
  await a.page.getByRole('button', { name: 'Agregar equipo' }).click();
  await a.page.fill('#it-code', 'VB-05'); await a.page.fill('#it-name', 'Repetido');
  await a.page.getByRole('button', { name: 'Guardar' }).click();
  check('no permite placas repetidas', await seen(a.page.getByRole('dialog').getByText('Ya hay un equipo con esa placa.')));
  await a.page.keyboard.press('Escape');
  await shot(a.page, 'inventario');

  // Reservar a nombre de un docente.
  const p1 = (await a.api('GET', '/loans/options')).body.data.people.find((p) => p.name.startsWith('Andrea'));
  const onBehalf = await a.api('POST', '/loans/bookings', { date: day(2), start_time: '12:45', end_time: '13:40', item_ids: [vb4.id], requested_by: p1.id });
  check('administración reserva a nombre de un docente', onBehalf.status === 201 && onBehalf.body.data.requester.id === p1.id);

  // ── Sin acceso ────────────────────────────────────────────────────────
  const s = await session('estudiante@sige.test');
  check('el estudiante no accede a reservas', (await s.api('GET', '/loans/options')).status === 403);
  check('el docente no administra préstamos', (await t.api('GET', '/loans/desk')).status === 403);

  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
