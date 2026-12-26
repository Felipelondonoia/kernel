// Validación en navegador del módulo Comunicar (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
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
  const shot = (page, name) => page.screenshot({ path: path.join(OUT, `comunicar-${name}.png`) });

  const session = async (email, opts = { viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1 }) => {
    // Hora de Colombia, para que las horas de los mensajes se vean como en la institución.
    const ctx = await browser.newContext({ ...opts, timezoneId: 'America/Bogota', locale: 'es-CO' });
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
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const counters = async (s) => (await s.api('GET', '/communication/counters')).body.data;

  // ── Acudiente: bandeja, avisos y circulares ───────────────────────────
  const f = await session('acudiente@sige.test');
  const c0 = await counters(f);
  check('el acudiente tiene avisos, un mensaje y una circular sin leer', c0.notifications > 0 && c0.messages === 1 && c0.announcements === 1, JSON.stringify(c0));
  await f.page.getByRole('link', { name: /Mensajes/ }).filter({ hasText: '1' }).waitFor();
  await f.page.getByRole('button', { name: /Avisos: \d+ sin leer/ }).click();
  await f.page.getByRole('list', { name: 'Avisos recientes' }).getByText(/no asistió a/).first().waitFor();
  check('la campana lista las inasistencias del día en un solo aviso', await f.page.getByText(/no asistió a \d+ clases|no asistió a una clase/).first().isVisible());
  await shot(f.page, 'avisos');
  await f.page.keyboard.press('Escape');

  await f.page.getByRole('link', { name: /Mensajes/ }).click();
  await f.page.getByRole('button', { name: /Coordinación Académica/ }).click();
  await f.page.getByText('Le escribimos para confirmar la reunión', { exact: false }).waitFor();
  await f.page.getByLabel('Escriba un mensaje').fill('Buenos días. Confirmo la asistencia el jueves. Gracias.');
  await f.page.keyboard.press('Enter');
  await f.page.getByText('Confirmo la asistencia el jueves.', { exact: false }).waitFor();
  check('al abrir la conversación queda leída y se puede responder', (await counters(f)).messages === 0);

  await f.page.getByRole('button', { name: /Paula Restrepo/ }).click();
  check('la conversación con la docente muestra su horario de atención', await seen(f.page.getByText(/Atiende: Lunes a viernes, 12:00 a 14:00/)));
  check('los mensajes leídos por la docente muestran «Leído»', await seen(f.page.getByText('Leído', { exact: true })));
  await shot(f.page, 'mensajes');

  // Nuevo mensaje sobre el otro hijo.
  await f.page.getByRole('button', { name: 'Nuevo mensaje' }).click();
  const dlg = f.page.getByRole('dialog');
  await dlg.getByRole('radio', { name: /^Hugo/ }).click();
  await dlg.getByRole('radio', { name: /Paula Restrepo/ }).waitFor();
  await dlg.getByText('Lengua castellana', { exact: false }).first().waitFor();
  const contactTexts = await dlg.getByRole('radiogroup', { name: 'Destinatario' }).innerText();
  check('los contactos muestran nombre y materia, nunca correo ni celular', !/@|\+57|\d{7,}/.test(contactTexts) && /Lengua castellana/.test(contactTexts));
  await dlg.getByRole('radio', { name: /Paula Restrepo/ }).click();
  await dlg.getByLabel('Mensaje').fill('Profesora, Hugo quedó con dudas en la lectura del cuento. ¿Puede orientarlo?');
  await dlg.getByRole('button', { name: 'Enviar' }).click();
  await toast(f.page, 'Mensaje enviado.');
  const convs = (await f.api('GET', '/messages/conversations')).body.data;
  const hugo = convs.find((cv) => cv.student.name.startsWith('Hugo'));
  check('el mensaje abre una conversación nueva sobre Hugo', convs.length === 3 && !!hugo);

  await f.page.getByRole('link', { name: /Circulares/ }).click();
  await f.page.getByRole('link', { name: /Proceso de matrícula 2027/ }).click();
  await f.page.getByRole('heading', { name: 'Proceso de matrícula 2027' }).waitFor();
  await f.page.waitForLoadState('networkidle');
  check('abrir la circular la marca como leída', (await counters(f)).announcements === 0);
  await f.page.goto(BASE + '/circulares');
  await f.page.getByRole('link', { name: /Ceremonia de clausura/ }).click();
  check('la circular confirmada muestra la confirmación', await seen(f.page.getByText(/Confirmó la lectura el/)));
  check('la familia no ve la lectura de los demás', !(await f.page.getByText('La leyeron').count()));

  await f.page.getByRole('link', { name: /Resumen semanal/ }).click();
  await f.page.getByRole('heading', { name: /Semana del/ }).waitFor();
  await f.page.getByRole('tab', { name: /Paola/ }).click();
  await f.page.getByText(/Asistió a \d+ de \d+ clases/).waitFor();
  check('el resumen semanal muestra asistencia, tareas y notas del hijo elegido',
    await seen(f.page.getByText('Tareas', { exact: true })) && await seen(f.page.getByText('Notas', { exact: true })));
  await shot(f.page, 'resumen');
  await f.page.getByRole('button', { name: 'Semana anterior' }).click();
  await f.page.waitForURL(/semana=/);
  check('se puede ir a la semana anterior', /semana=2026-11-16/.test(f.page.url()), f.page.url().split('?')[1]);

  check('la familia no puede publicar circulares', (await f.api('POST', '/announcements', { title: 'x', body: 'x', audience: { targets: ['guardians'] } })).status === 403);
  const foreignConv = (await f.api('GET', '/messages/conversations/3')).status;
  check('la familia no puede leer conversaciones ajenas', foreignConv === 403, String(foreignConv));

  // ── Docente: responde, horario, circular a sus grupos e inasistencia ──
  const t = await session('docente@sige.test');
  check('la docente tiene mensajes sin leer de la familia', (await counters(t)).messages >= 2);
  await t.page.getByRole('link', { name: /Mensajes/ }).click();
  await t.page.getByRole('button', { name: /Acudiente Demo/ }).first().click();
  await t.page.getByText('Hugo quedó con dudas', { exact: false }).waitFor();
  await t.page.getByLabel('Escriba un mensaje').fill('Con gusto. Mañana lo reviso con él en la clase de lengua.');
  await t.page.getByRole('button', { name: 'Enviar' }).click();
  await t.page.getByText('Mañana lo reviso con él', { exact: false }).waitFor();
  await t.page.getByRole('button', { name: 'Horario de atención' }).click();
  await t.page.getByRole('checkbox', { name: 'Atiende el sábado' }).click();
  await t.page.getByLabel('Desde (Sábado)').fill('08:00');
  await t.page.getByLabel('Hasta (Sábado)').fill('10:00');
  await t.page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();
  await toast(t.page, 'Horario de atención guardado.');
  const hours = (await t.api('GET', '/messages/settings')).body.data.text;
  check('la docente actualiza su horario de atención', hours === 'Lunes a viernes, 12:00 a 14:00; Sábado, 8:00 a 10:00', hours);

  await t.page.goto(BASE + '/circulares/nueva');
  await t.page.getByText('grupos donde dicta clase o es director', { exact: false }).waitFor();
  await t.page.getByRole('button', { name: '701', exact: true }).click();
  await t.page.getByLabel('Título').fill('Reunión de familias del grupo 701');
  await t.page.getByLabel('Contenido').fill('Las invito a la reunión de cierre del año el lunes 30 de noviembre a las 6:30 a. m. en el aula 701.');
  await t.page.getByRole('switch', { name: 'Pedir confirmación de lectura' }).click();
  await shot(t.page, 'nueva-circular');
  await t.page.getByRole('button', { name: 'Publicar' }).click();
  await toast(t.page, /Circular publicada para \d+ destinatarios/);
  await t.page.getByText('Lectura', { exact: true }).waitFor();
  check('la docente publica a las familias de su grupo y ve la lectura', await seen(t.page.getByText('Sin confirmar')));
  check('la docente no puede escribir a docentes ni a toda la institución',
    (await t.api('POST', '/announcements', { title: 'x', body: 'x', audience: { targets: ['teachers'] } })).status === 422);

  // Inasistencia: la docente toma asistencia del 26 de noviembre en 601 y marca ausente a Paola.
  const day = (await t.api('GET', '/my-day?date=2026-11-26')).body.data;
  const cls = day.classes.find((c) => c.offering.group?.code === '601');
  const opened = await t.api('POST', '/class-sessions', { schedule_id: cls.schedule_id, date: '2026-11-26' });
  const detail = (await t.api('GET', `/class-sessions/${opened.body.data.id}`)).body.data;
  const paola = detail.students.find((s) => /Paola/.test(s.student.name));
  const before = (await counters(f)).notifications;
  await t.api('PUT', `/class-sessions/${opened.body.data.id}/attendance`, { records: [{ sse_id: paola.sse_id, status: 'absent' }] });
  const notes = (await f.api('GET', '/notifications?per_page=5')).body.data;
  check('al marcar la ausencia, la familia recibe el aviso al instante', (await counters(f)).notifications === before + 1 && /Paola no asistió a una clase el jueves 26 de noviembre/.test(notes[0].title), notes[0].title);
  await t.api('PUT', `/class-sessions/${opened.body.data.id}/attendance`, { records: [{ sse_id: paola.sse_id, status: 'present' }] });
  check('si la ausencia se corrige, el aviso desaparece', (await counters(f)).notifications === before);

  // ── Acudiente en el celular ───────────────────────────────────────────
  const m = await session('acudiente@sige.test', { ...devices['iPhone 13'] });
  await m.page.goto(BASE + '/mensajes');
  await m.page.getByRole('button', { name: /Paula Restrepo/ }).first().click();
  await m.page.getByText('Mañana lo reviso con él', { exact: false }).waitFor();
  check('en el celular la conversación ocupa la pantalla y tiene botón para volver', await seen(m.page.getByRole('button', { name: 'Volver a conversaciones' })));
  await shot(m.page, 'movil-mensajes');
  await m.page.goto(BASE + '/resumen-semanal?estudiante=' + hugo.student.id);
  await m.page.getByText(/Asistió a \d+ de \d+ clases/).waitFor();
  await shot(m.page, 'movil-resumen');

  // ── Coordinación: lectura de circulares y agenda ──────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(BASE + '/circulares?box=all');
  await c.page.getByRole('link', { name: /Ceremonia de clausura/ }).click();
  await c.page.getByText('La leyeron').waitFor();
  const stats = (await c.api('GET', '/announcements/1')).body.data.stats;
  check('coordinación ve cuántos leyeron y confirmaron la circular de rectoría', stats.recipients === 189 && stats.read > 100 && stats.acknowledged > 0, JSON.stringify(stats));
  const pending = (await c.api('GET', '/announcements/1/recipients?filter=unacknowledged')).body.meta.total;
  check('la lista «Sin confirmar» cuadra con las cifras', pending === stats.recipients - stats.acknowledged, `${pending}`);
  await shot(c.page, 'lectura');

  await c.page.goto(BASE + '/agenda?mes=2026-12');
  await c.page.getByText('Ceremonia de clausura y entrega de informes finales').waitFor();
  await c.page.getByRole('button', { name: 'Nuevo evento' }).click();
  const ev = c.page.getByRole('dialog');
  await ev.getByLabel('Título').fill('Entrega de informes de recuperación');
  await ev.getByLabel('Fecha').fill('2026-12-02');
  await ev.getByLabel('Inicio').fill('07:00');
  await ev.getByLabel('Fin').fill('09:00');
  await ev.getByLabel('Lugar (opcional)').fill('Coordinación');
  await ev.getByRole('radio', { name: 'Por grados' }).click();
  await ev.getByRole('button', { name: 'Sexto' }).click();
  await ev.getByRole('button', { name: 'Guardar' }).click();
  await toast(c.page, 'Evento publicado en la agenda.');
  await c.page.getByText('Entrega de informes de recuperación').waitFor();
  check('coordinación publica un evento para un grado', await seen(c.page.getByText('Acudientes · Sexto')));
  await c.page.locator('[data-sonner-toast]').first().waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
  await shot(c.page, 'agenda');
  const famEvents = (await f.api('GET', '/events?from=2026-12-01&to=2026-12-31')).body.data.map((e) => e.title);
  check('la familia de sexto ve el evento nuevo y no la reunión de docentes',
    famEvents.includes('Entrega de informes de recuperación') && !famEvents.includes('Comisión de evaluación y promoción'), famEvents.join(' | '));

  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
