// Validación en navegador del módulo Analítica y alerta temprana (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const fs = require('node:fs');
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `analitica-${name}.png`), fullPage });
  const seen = (loc) => loc.first().waitFor({ timeout: 15000 }).then(() => true, () => false);

  const session = async (email, opts = {}) => {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO', acceptDownloads: true, ...opts });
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

  // ── Coordinación: tablero ────────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.getByRole('link', { name: 'Analítica' }).click();
  await c.page.waitForURL(/analitica/);
  check('el tablero muestra los indicadores del corte', await seen(c.page.getByText('Estudiantes con alguna asignatura en Bajo')));
  check('avisa que el cuarto periodo sigue abierto', await seen(c.page.getByText(/Cuarto periodo sigue abierto/)));
  const ov = (await c.api('GET', '/analytics/overview')).body.data;
  check('el semáforo cuenta 210 estudiantes', ov.kpis.risk.red + ov.kpis.risk.yellow + ov.kpis.risk.green === 210, JSON.stringify(ov.kpis.risk));
  check('incluye situaciones de convivencia por tipo', ov.kpis.cases?.total === 4);
  check('trae cuatro cortes en la evolución', ov.trend.length === 4 && ov.trend.every((t) => t.average !== null));
  check('dibuja la gráfica de evolución y de desempeños', await seen(c.page.locator('.recharts-line-curve')) && (await c.page.locator('.recharts-bar-rectangle').count()) >= 4);
  check('lista mortalidad por grupo, asignatura y docente', await seen(c.page.getByText('Por grupo')) && await seen(c.page.getByText('Por asignatura')) && await seen(c.page.getByText('Por docente')));
  await shot(c.page, 'tablero', true);

  await c.page.getByRole('combobox', { name: 'Corte' }).click();
  await c.page.getByRole('option', { name: 'Primer periodo' }).click();
  check('al cambiar a un corte cerrado desaparece el aviso de parcial', await c.page.getByText(/sigue abierto/).waitFor({ state: 'detached', timeout: 15000 }).then(() => true, () => false));
  await c.page.getByRole('combobox', { name: 'Grado' }).click();
  await c.page.getByRole('option', { name: 'Octavo' }).click();
  await c.page.waitForURL(/nivel=/);
  const g8 = (await c.api('GET', `/analytics/overview?${new URL(c.page.url()).searchParams.toString().replace('nivel', 'level_id').replace('corte', 'assessment_period_id')}`)).body.data;
  check('el filtro por grado limita a un grupo', g8.by_group.length === 1 && g8.by_group[0].name === '801', g8.by_group.map((x) => x.name).join(','));

  // ── Coordinación: alertas y seguimiento ──────────────────────────────
  await c.page.goto(BASE + '/analitica?vista=alertas&riesgo=red');
  check('las alertas rojas explican la causa', await seen(c.page.getByText(/Desempeño Bajo en \d asignaturas/)));
  check('una alerta por inasistencia muestra el porcentaje', await seen(c.page.getByText(/Fallas sin excusa: \d+(,\d)? %/)));
  check('la situación tipo III aparece con su código', await seen(c.page.getByText(/tipo III.*CONV-2026-0004/)));
  await shot(c.page, 'alertas');
  await c.page.getByRole('tab', { name: /Sin seguimiento/ }).click();
  const first = c.page.getByRole('list', { name: 'Estudiantes con alerta' }).getByRole('listitem').first();
  await first.waitFor();
  const studentName = (await first.getByRole('link').first().textContent()).trim();
  await first.getByRole('button', { name: 'Registrar seguimiento' }).click();
  const dlg = c.page.getByRole('dialog');
  await dlg.getByLabel('Qué se hizo o se acordó').fill('Se citó a la familia para el lunes y se acordó revisar las tareas cada semana.');
  await shot(c.page, 'seguimiento');
  await dlg.getByRole('button', { name: 'Guardar seguimiento' }).click();
  check('registra el seguimiento', await toast(c.page, /Seguimiento registrado/));
  check('el estudiante sale de la lista sin seguimiento', await c.page.getByRole('link', { name: studentName, exact: true }).waitFor({ state: 'detached', timeout: 15000 }).then(() => true, () => false));

  await c.page.goto(BASE + '/analitica?vista=alertas&riesgo=red');
  await c.page.getByRole('link', { name: studentName, exact: true }).click();
  await c.page.waitForURL(/tab=alertas/);
  check('la ficha del estudiante muestra el semáforo y el historial', await seen(c.page.getByText('Se citó a la familia para el lunes', { exact: false })));
  await shot(c.page, 'ficha', true);
  await c.page.getByRole('tab', { name: 'Línea de tiempo' }).click();
  check('el seguimiento queda en la línea de tiempo', await seen(c.page.getByText(/Seguimiento de alerta/)));

  // Reglas del semáforo
  await c.page.goto(BASE + '/analitica');
  await c.page.getByRole('button', { name: 'Reglas del semáforo' }).click();
  const rd = c.page.getByRole('dialog');
  await rd.getByLabel('Asignaturas en desempeño Bajo en el corte').first().fill('5');
  await shot(c.page, 'reglas');
  await rd.getByRole('button', { name: 'Guardar' }).click();
  check('guarda las reglas', await toast(c.page, /Reglas guardadas/));
  const after = (await c.api('GET', '/analytics/overview')).body.data.kpis.risk.red;
  check('subir el umbral reduce los estudiantes en rojo', after < ov.kpis.risk.red, `${ov.kpis.risk.red} → ${after}`);
  const rules = (await c.api('GET', '/analytics/rules')).body.data;
  await c.api('PUT', '/analytics/rules', rules.defaults);
  check('rechaza un umbral rojo menor que el amarillo', (await c.api('PUT', '/analytics/rules', { ...rules.defaults, red_failing_subjects: 1, yellow_failing_subjects: 2 })).status === 422);

  // ── Comisión de evaluación ───────────────────────────────────────────
  await c.page.goto(BASE + '/analitica?vista=comision');
  check('el consolidado muestra la definitiva y el estado de promoción', await seen(c.page.getByText('Pendientes de nivelación')) && await seen(c.page.getByRole('cell', { name: 'Promovido' })));
  await shot(c.page, 'comision');
  const [xlsx] = await Promise.all([c.page.waitForEvent('download'), c.page.getByRole('button', { name: 'Excel' }).click()]);
  const xlsxBuf = fs.readFileSync(await xlsx.path());
  check('descarga el consolidado en Excel', xlsxBuf.subarray(0, 2).toString() === 'PK' && xlsx.suggestedFilename().endsWith('.xlsx'), xlsx.suggestedFilename());
  const [pdf] = await Promise.all([c.page.waitForEvent('download'), c.page.getByRole('button', { name: 'PDF' }).click()]);
  const pdfPath = await pdf.path();
  check('descarga el consolidado en PDF', fs.readFileSync(pdfPath).subarray(0, 4).toString() === '%PDF');
  fs.copyFileSync(pdfPath, path.join(require('node:os').tmpdir(), 'analitica-comision.pdf'));

  // ── Reporte DANE (rectoría) ──────────────────────────────────────────
  const r = await session('rectoria@sige.test');
  await r.page.goto(BASE + '/analitica?vista=dane');
  check('el reporte DANE muestra matrícula por sexo', await seen(r.page.getByText('Matrícula por grado y sexo')));
  const dane = (await r.api('GET', '/analytics/dane')).body.data;
  check('el total por sexo coincide con la matrícula', dane.by_sex.total.total === 210 && dane.by_sex.total.unknown === 0, JSON.stringify(dane.by_sex.total));
  check('aclara que no reemplaza el formulario oficial', await seen(r.page.getByText(/No reemplaza el formulario oficial/)));
  await shot(r.page, 'dane', true);

  // ── Docente: su alcance ──────────────────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Analítica' }).click();
  check('el docente ve sus asignaturas y grupos', await seen(t.page.getByText(/Sus asignaturas y los grupos que dirige/)));
  const tov = (await t.api('GET', '/analytics/overview')).body.data;
  check('el docente no ve la tabla por docente ni la convivencia', tov.by_teacher === null && tov.kpis.cases === null);
  check('el docente no tiene reporte DANE', !(await t.page.getByRole('tab', { name: /Reporte DANE/ }).count()) && (await t.api('GET', '/analytics/dane')).status === 403);
  const talerts = (await t.api('GET', '/analytics/alerts?risk=red')).body.data.students;
  const coex = talerts.flatMap((s) => s.reasons).filter((x) => x.code === 'coexistence');
  check('al docente la convivencia le llega sin detalle', coex.every((x) => !/CONV-/.test(x.text)), coex.map((x) => x.text).join(' | '));
  await t.page.goto(BASE + '/analitica?vista=alertas');
  await seen(t.page.getByRole('list', { name: 'Estudiantes con alerta' }));
  await shot(t.page, 'docente-alertas');

  // Celular
  const m = await session('coordinacion@sige.test', { ...devices['iPhone 13'] });
  await m.page.goto(BASE + '/analitica');
  check('el tablero se ve en celular', await seen(m.page.getByText('Semáforo de riesgo')));
  await shot(m.page, 'celular');

  // Acudiente: sin acceso
  const g = await session('acudiente@sige.test');
  check('el acudiente no ve Analítica', !(await g.page.getByRole('link', { name: 'Analítica' }).count()) && (await g.api('GET', '/analytics/options')).status === 403);

  check('sin errores de JavaScript en las páginas', errors.length === 0, errors.slice(0, 3).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok);
  console.log(`\n${results.length - failed.length}/${results.length} verificaciones correctas`);
  process.exit(failed.length ? 1 : 0);
})();
