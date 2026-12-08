// Validación en navegador del módulo de calificaciones (datos reales del seeder demo).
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

  const session = async (email) => {
    const ctx = await browser.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 1 });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.getByRole('heading', { name: /Hola/ }).waitFor();
    const api = async (method, url, body) => {
      const r = await page.request.fetch(BASE + '/api/v1' + url, {
        method, data: body, headers: { Accept: 'application/json', Referer: BASE + '/', 'X-XSRF-TOKEN': decodeURIComponent((await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '') },
      });
      return { status: r.status(), body: await r.json().catch(() => null) };
    };
    return { ctx, page, api };
  };
  const toast = async (page, re) => { await page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 8000 }); return true; };

  // ── Docente ──────────────────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Calificaciones' }).click();
  await t.page.getByRole('heading', { name: 'Calificaciones' }).waitFor();
  await t.page.locator('tbody tr a:has-text("Calificar")').first().waitFor();
  const rows = await t.page.locator('tbody tr').count();
  const own = (await t.api('GET', '/gradebook/offerings')).body.data.offerings;
  check('docente ve solo sus asignaturas', rows === own.length && own.every((o) => o.is_mine), `${rows} planillas`);
  await t.page.screenshot({ path: `${OUT}/notas-01-planillas-docente.png` });

  await t.page.locator('tbody tr a:has-text("Calificar")').first().click();
  await t.page.getByRole('table', { name: 'Planilla de calificaciones' }).waitFor();
  const book = (await t.api('GET', `/gradebook/offerings/${own[0].id}`)).body.data;
  check('abre en el corte abierto', book.assessment_period.status === 'open' && (await t.page.getByRole('tab', { selected: true }).innerText()).includes(book.assessment_period.name));

  // Columna sin notas (las dos últimas actividades del cuarto corte del seeder).
  const col = book.assessments.findIndex((a) => a.graded_count === 0);
  const row0 = t.page.locator('tbody tr').first();
  const scoreText = async () => (await row0.locator('[data-testid="period-score"]').innerText()).replace(/\s+/g, ' ');
  const before = await scoreText();
  check('nota parcial antes de completar', before.includes('parcial'), before);

  // Digitar la columna completa con Enter (navegación vertical).
  const cell = (r, c) => t.page.locator(`[data-cell="${r}-${c}"]`);
  await cell(0, col).click();
  for (let r = 0; r < book.students.length; r++) {
    await t.page.keyboard.type(r === 0 ? '4,5' : String(3 + (r % 3)));
    await t.page.keyboard.press('Enter');
  }
  const focused = await t.page.evaluate(() => document.activeElement?.getAttribute('data-cell'));
  check('Enter baja a la siguiente fila', focused === null || focused === `${book.students.length - 1}-${col}`, String(focused));
  const live = await scoreText();
  check('la nota del corte se recalcula al digitar', live !== before, `${before} → ${live}`);

  // Nota inválida: se marca y bloquea el guardado; Esc la deshace.
  const other = book.assessments.findIndex((a, i) => a.graded_count === 0 && i !== col);
  await cell(0, other).click(); await t.page.keyboard.type('6');
  check('nota fuera de escala marcada', (await cell(0, other).getAttribute('aria-invalid')) === 'true' && await t.page.getByText('1 nota(s) inválida(s)').isVisible());
  check('guardar deshabilitado con errores', await t.page.getByRole('button', { name: /^Guardar/ }).isDisabled());
  await t.page.keyboard.press('Escape');
  check('Esc deshace la celda', (await cell(0, other).inputValue()) === '');

  const saveBtn = t.page.getByRole('button', { name: /^Guardar/ });
  check('contador de cambios', (await saveBtn.innerText()).includes(`(${book.students.length})`), await saveBtn.innerText());
  await t.page.screenshot({ path: `${OUT}/notas-02-planilla-editando.png` });
  await saveBtn.click();
  check('guardar notas', await toast(t.page, /nota\(s\) guardada\(s\)/));
  const saved = (await t.api('GET', `/gradebook/offerings/${own[0].id}`)).body.data;
  const s0 = saved.students[0];
  check('persistida en el servidor', s0.grades[book.assessments[col].id]?.score === 4.5);
  check('promedio del servidor = promedio en pantalla', (await scoreText()).startsWith(String(s0.period.score).replace('.', ',')), `${s0.period.score} / ${await scoreText()}`);

  // Actividades: el total no puede pasar de 100 %.
  check('total de actividades al 100 %', (await t.page.getByTestId('weight-total').innerText()).includes('100 % de 100 %'));
  check('no permite crear más actividades', await t.page.getByRole('button', { name: 'Actividad' }).isDisabled());

  // Corte cerrado: solo lectura y solicitud de cambio.
  await t.page.getByRole('tab').first().click();
  await t.page.getByText(/Corte cerrado/).waitFor();
  check('corte cerrado es de solo lectura', (await t.page.locator('[data-cell]').count()) === 0);
  const c1 = (await t.api('GET', `/gradebook/offerings/${own[0].id}?assessment_period_id=${saved.assessment_periods[0].id}`)).body.data;
  const a1 = c1.assessments[0];
  const original = c1.students[0].grades[a1.id].score;
  const target = original === 4.8 ? 4.7 : 4.8;
  await t.page.locator('tbody tr').first().hover();
  await t.page.getByRole('button', { name: `Solicitar cambio: ${a1.title} · ${c1.students[0].student.name}` }).click();
  await t.page.fill('#requested_score', String(target).replace('.', ','));
  await t.page.fill('#reason', 'Error de digitación detectado al revisar el cuaderno');
  await t.page.screenshot({ path: `${OUT}/notas-03-solicitud-cambio.png` });
  await t.page.getByRole('button', { name: 'Enviar solicitud' }).click();
  check('solicitud de cambio enviada', await toast(t.page, /Solicitud enviada/));
  check('la nota no cambia sin aprobación', (await t.api('GET', `/gradebook/offerings/${own[0].id}?assessment_period_id=${c1.assessment_period.id}`)).body.data.students[0].grades[a1.id].score === original);

  await t.page.getByRole('tab', { name: 'Definitiva' }).click();
  await t.page.getByRole('table', { name: 'Notas definitivas' }).waitFor();
  check('definitiva proyectada mientras el 4.º corte está abierto', (await t.page.locator('[data-testid="final-score"]').first().innerText()).includes('proyección'));
  await t.page.screenshot({ path: `${OUT}/notas-04-definitiva.png` });

  await t.page.goto(BASE + '/calificaciones/cortes');
  check('docente no accede al cierre de cortes', await t.page.getByText('Acceso no autorizado').first().waitFor({ timeout: 8000 }).then(() => true, () => false));
  await t.ctx.close();

  // ── Coordinación ─────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(BASE + '/calificaciones');
  await c.page.locator('tbody tr a').first().waitFor();
  const all = (await c.api('GET', '/gradebook/offerings')).body.data.offerings.length;
  check('coordinación ve todas las planillas', all > own.length, `${all}`);
  await c.page.getByRole('link', { name: /Solicitudes/ }).click();
  await c.page.getByRole('button', { name: /Aprobar solicitud/ }).first().waitFor();
  await c.page.screenshot({ path: `${OUT}/notas-05-solicitudes.png` });
  await c.page.getByRole('button', { name: /Rechazar solicitud/ }).first().click();
  await c.page.getByRole('button', { name: 'Rechazar', exact: true }).click();
  check('rechazar exige observación', await c.page.getByText('Indique por qué se rechaza la solicitud.').isVisible());
  await c.page.keyboard.press('Escape');
  await c.page.getByRole('button', { name: /Aprobar solicitud/ }).first().click();
  await c.page.getByRole('button', { name: 'Aprobar y aplicar' }).click();
  check('aprobar solicitud', await toast(c.page, /nota fue actualizada/));
  const after = (await c.api('GET', `/gradebook/offerings/${own[0].id}?assessment_period_id=${c1.assessment_period.id}`)).body.data.students[0].grades[a1.id].score;
  check('nota aplicada tras aprobar', after === target, `${original} → ${after}`);

  await c.page.goto(BASE + '/calificaciones/cortes');
  await c.page.getByText('Siguiente por cerrar').waitFor();
  await c.page.getByText(/asignatura\(s\) pendientes/).waitFor();
  check('lista de pendientes antes del cierre', (await c.page.locator('table').first().locator('tbody tr').count()) > 0);
  await c.page.screenshot({ path: `${OUT}/notas-06-cortes-cierre.png` });
  await c.page.getByRole('button', { name: /Cerrar cuarto/ }).click();
  await c.page.getByRole('button', { name: 'Cerrar corte' }).click();
  check('no cierra con notas pendientes', await toast(c.page, /no están listas para cerrar/));
  await c.ctx.close();

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok);
  console.log(`\n${results.length - failed.length}/${results.length} verificaciones OK`);
  process.exit(failed.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
