// Validación en navegador del horario general con arrastrar y soltar (mouse real, datos reales).
// Requiere backend y frontend activos y base recién sembrada.
const path = require('node:path');
const { chromium } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';
const toMin = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok) => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name); };
  const ctx = await browser.newContext({ viewport: { width: 2100, height: 1150 }, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(e.message));
  const api = async (method, url, body) => {
    const r = await page.request.fetch(BASE + '/api/v1' + url, {
      method, data: body, headers: { Accept: 'application/json', Referer: BASE + '/', 'X-XSRF-TOKEN': decodeURIComponent((await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '') },
    });
    return { status: r.status(), body: await r.json().catch(() => null) };
  };
  const master = async () => (await api('GET', '/schedules/master')).body.data;

  await page.goto(BASE + '/login');
  await page.fill('#email', 'coordinacion@sige.test'); await page.fill('#password', PASS);
  await page.click('button:has-text("Ingresar")');
  await page.getByRole('heading', { name: /Hola/ }).waitFor();
  await page.getByRole('button', { name: 'Plegar menú' }).click();

  // Índice de ocupación (mismo criterio que la interfaz) para elegir casos reales.
  const build = (d) => {
    const seqs = (b) => d.class_periods.filter((p) => toMin(p.start_time) < toMin(b.end_time) && toMin(p.end_time) > toMin(b.start_time)).map((p) => p.sequence);
    const g = new Map(); const t = new Map();
    for (const b of d.blocks) for (const s of seqs(b)) {
      const kg = `${b.group.id}:${b.weekday}:${s}`; g.set(kg, [...(g.get(kg) ?? []), b]);
      if (b.teacher) { const kt = `${b.teacher.id}:${b.weekday}:${s}`; t.set(kt, [...(t.get(kt) ?? []), b]); }
    }
    const avail = new Map(d.teachers.map((x) => [x.id, x.availability]));
    const unavailable = (tid, day, p) => { const a = avail.get(tid); return !!a?.length && !a.some((x) => x.weekday === day && x.start_time <= p.start_time && x.end_time >= p.end_time); };
    return { g, t, seq: (b) => seqs(b)[0], unavailable };
  };
  const cellSel = (gid, day, seq) => `[data-cell="group:${gid}:${day}:${seq}"]`;
  const blockSel = (gid, b, seqOf) => `${cellSel(gid, b.weekday, seqOf(b))} [data-block-id="${b.id}"]`;
  const drag = async (fromSel, toSel) => {
    const from = await page.locator(fromSel).first().boundingBox();
    const to = await page.locator(toSel).first().boundingBox();
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(from.x + from.width / 2 + 8, from.y + from.height / 2 + 8, { steps: 4 });
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 20 });
    return async () => page.mouse.up();
  };
  const freshBlock = async (id) => (await master()).blocks.find((b) => b.id === id);

  await page.goto(BASE + '/horarios/general');
  await page.locator('[data-slot="master-block"]').first().waitFor();
  let d = await master();
  const teacherRows = await page.getByRole('rowheader').count();
  check(`grilla con ${d.teachers.length} docentes y ${d.groups.length} grupos de la jornada`, teacherRows === d.teachers.length + d.groups.length);
  check('bloques en filas de docentes y de grupos', (await page.locator('[data-slot="master-block"]').count()) >= d.blocks.length);
  check('sin horas pendientes al inicio', await page.getByText('Todas las asignaturas de esta jornada tienen su horario completo.').isVisible());
  await page.screenshot({ path: `${OUT}/28-horario-general.png` });

  // 1) Mover a una celda libre (grupo y docente libres, docente disponible) y deshacer.
  let ix = build(d);
  const g601 = d.groups.find((g) => g.code === '601');
  let moveCase = null;
  for (const b of d.blocks.filter((x) => x.group.id === g601.id && x.teacher)) {
    for (const day of d.days) for (const p of d.class_periods) {
      if (!moveCase && !ix.g.get(`${g601.id}:${day}:${p.sequence}`) && !ix.t.get(`${b.teacher.id}:${day}:${p.sequence}`) && !ix.unavailable(b.teacher.id, day, p)) moveCase = { b, day, p };
    }
  }
  let release = await drag(blockSel(g601.id, moveCase.b, ix.seq), cellSel(g601.id, moveCase.day, moveCase.p.sequence));
  const freeStatus = await page.locator(cellSel(g601.id, moveCase.day, moveCase.p.sequence)).getAttribute('data-status');
  await page.screenshot({ path: `${OUT}/29-arrastrando.png` });
  await release();
  await page.getByText(/movida a/).waitFor();
  let moved = await freshBlock(moveCase.b.id);
  check('arrastrar a celda libre (marcada en verde) mueve la clase', freeStatus === 'free' && moved.weekday === moveCase.day && moved.start_time === moveCase.p.start_time);
  await page.getByRole('button', { name: 'Deshacer' }).first().click();
  await page.waitForTimeout(1200);
  moved = await freshBlock(moveCase.b.id);
  check('deshacer devuelve la clase a su hora original', moved.weekday === moveCase.b.weekday && moved.start_time === moveCase.b.start_time);

  // 2) Intercambio válido dentro del grupo.
  await page.reload(); await page.locator('[data-slot="master-block"]').first().waitFor();
  d = await master(); ix = build(d);
  const mine = d.blocks.filter((x) => x.group.id === g601.id && x.teacher);
  let swapCase = null;
  for (const a of mine) for (const c of mine) {
    if (swapCase || a.id === c.id || a.teacher.id === c.teacher.id) continue;
    const busy = (tid, b) => (ix.t.get(`${tid}:${b.weekday}:${ix.seq(b)}`) ?? []).some((x) => x.id !== a.id && x.id !== c.id);
    const pa = d.class_periods.find((p) => p.sequence === ix.seq(c)); const pc = d.class_periods.find((p) => p.sequence === ix.seq(a));
    if (!busy(a.teacher.id, c) && !busy(c.teacher.id, a) && !ix.unavailable(a.teacher.id, c.weekday, pa) && !ix.unavailable(c.teacher.id, a.weekday, pc)) swapCase = { a, c };
  }
  release = await drag(blockSel(g601.id, swapCase.a, ix.seq), blockSel(g601.id, swapCase.c, ix.seq));
  const swapStatus = await page.locator(cellSel(g601.id, swapCase.c.weekday, ix.seq(swapCase.c))).getAttribute('data-status');
  await release();
  await page.getByText(/Intercambiadas/).waitFor();
  const [na, nc] = [await freshBlock(swapCase.a.id), await freshBlock(swapCase.c.id)];
  check('soltar sobre otra clase del grupo las intercambia', swapStatus === 'swap' && na.weekday === swapCase.c.weekday && na.start_time === swapCase.c.start_time && nc.weekday === swapCase.a.weekday && nc.start_time === swapCase.a.start_time);

  // 3) Destino bloqueado: el docente ya dicta en otro grupo a esa hora → no se guarda.
  await page.reload(); await page.locator('[data-slot="master-block"]').first().waitFor();
  d = await master(); ix = build(d);
  let blocked = null;
  for (const b of d.blocks.filter((x) => x.group.id === g601.id && x.teacher)) {
    for (const other of d.blocks.filter((x) => x.teacher?.id === b.teacher.id && x.group.id !== g601.id)) {
      if (!blocked && !(ix.g.get(`${g601.id}:${other.weekday}:${ix.seq(other)}`) ?? []).length) blocked = { b, day: other.weekday, seq: ix.seq(other) };
    }
  }
  if (blocked) {
    release = await drag(blockSel(g601.id, blocked.b, ix.seq), cellSel(g601.id, blocked.day, blocked.seq));
    const st = await page.locator(cellSel(g601.id, blocked.day, blocked.seq)).getAttribute('data-status');
    await release();
    await page.getByText('En esa hora el docente o el grupo ya tienen otra clase.').waitFor();
    const same = await freshBlock(blocked.b.id);
    check('destino con docente ocupado se marca bloqueado y no se guarda', st === 'blocked' && same.weekday === blocked.b.weekday && same.start_time === blocked.b.start_time);
  } else {
    check('caso de destino bloqueado encontrado en los datos', false);
  }

  // 4) Horas pendientes: retirar una clase por API y programarla desde la bandeja.
  const victim = d.blocks.find((x) => x.group.id === g601.id && x.teacher);
  await api('DELETE', `/schedules/${victim.id}`);
  await page.reload();
  const chip = page.locator('[data-slot="pending-chip"]').first();
  await chip.waitFor();
  check('la bandeja muestra la hora pendiente', (await page.getByText('1 horas clase sin programar').count()) === 1);
  d = await master(); ix = build(d);
  release = await drag('[data-slot="pending-chip"]', cellSel(g601.id, victim.weekday, ix.seq(victim)));
  await release();
  await page.getByText(/programada el/).waitFor();
  await page.getByText('Todas las asignaturas de esta jornada tienen su horario completo.').waitFor();
  check('arrastrar desde la bandeja programa la clase', true);

  // 5) Excepción: mover una clase de la docente de hora cátedra al viernes (no disponible) → autorizar con motivo.
  await page.reload(); await page.locator('[data-slot="master-block"]').first().waitFor();
  d = await master(); ix = build(d);
  const lucia = d.teachers.find((t) => t.availability.length > 0);
  let exc = null;
  for (const b of d.blocks.filter((x) => x.teacher?.id === lucia?.id)) {
    for (const p of d.class_periods) {
      if (!exc && !ix.g.get(`${b.group.id}:5:${p.sequence}`) && !ix.t.get(`${lucia.id}:5:${p.sequence}`)) exc = { b, p };
    }
  }
  if (exc) {
    release = await drag(blockSel(exc.b.group.id, exc.b, ix.seq), cellSel(exc.b.group.id, 5, exc.p.sequence));
    const st = await page.locator(cellSel(exc.b.group.id, 5, exc.p.sequence)).getAttribute('data-status');
    await release();
    await page.getByRole('heading', { name: 'Autorizar excepción' }).waitFor();
    await page.locator('#master-override-reason').fill('Reunión de padres el jueves; se pasa la clase al viernes');
    await page.screenshot({ path: `${OUT}/30-autorizar-excepcion.png` });
    await page.getByRole('button', { name: 'Autorizar y guardar' }).click();
    await page.getByText(/movida a/).waitFor();
    const ok = await freshBlock(exc.b.id);
    check('fuera de disponibilidad: advertencia, autorización con motivo y queda marcada', st === 'warn' && ok.weekday === 5 && ok.is_override);
  } else {
    check('caso de excepción encontrado en los datos', false);
  }

  // 6) Jornada de la tarde.
  await page.getByRole('combobox', { name: 'Jornada' }).click();
  await page.getByRole('option', { name: 'Tarde' }).click();
  await page.getByText(/Jornada tarde/).waitFor();
  check('cambiar a la jornada de la tarde muestra sus grupos', await page.getByRole('rowheader', { name: /602/ }).isVisible());
  check('sin errores de JavaScript', errors.length === 0);
  if (errors.length) console.log(errors);

  // 7) Rol sin permiso de edición: Rectoría consulta, no arrastra.
  const ctx2 = await browser.newContext({ viewport: { width: 1600, height: 1000 } });
  const p2 = await ctx2.newPage();
  await p2.goto(BASE + '/login');
  await p2.fill('#email', 'rectoria@sige.test'); await p2.fill('#password', PASS);
  await p2.click('button:has-text("Ingresar")');
  await p2.getByRole('heading', { name: /Hola/ }).waitFor();
  await p2.goto(BASE + '/horarios/general');
  await p2.locator('[data-slot="master-block"]').first().waitFor();
  check('rectoría ve el horario general sin poder arrastrar', (await p2.locator('[data-slot="master-block"][aria-disabled="true"]').count()) > 0 && !(await p2.getByText(/Arrastre una clase/).isVisible()));
  await ctx2.close();

  await browser.close();
  const failed = results.filter((r) => !r[1]).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones correctas`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
