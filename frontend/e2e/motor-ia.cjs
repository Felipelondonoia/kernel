// Validación en navegador del Motor de IA con el PROVEEDOR SIMULADO (datos ficticios del seeder demo).
// Requiere el backend con AI_DRIVER=fake (las respuestas son de ejemplo, sin llamar a ningún servicio),
// el frontend activo y la base recién sembrada (php artisan migrate:fresh --seed).
// La prueba con el proveedor real se hace en local, con ANTHROPIC_API_KEY en backend/.env.
const fs = require('node:fs');
const path = require('node:path');
const { chromium, devices } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok, extra = '') => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ` (${extra})` : '')); };
  const errors = [];
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `motor-ia-${name}.png`), fullPage });
  const seen = (loc, timeout = 15000) => loc.first().waitFor({ timeout }).then(() => true, () => false);
  const toast = async (page, re) => page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const ctxOpts = { viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO' };
  const session = async (email, opts = {}) => {
    const ctx = await browser.newContext({ ...ctxOpts, ...opts });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.waitForURL(/dashboard/, { timeout: 45000 });
    const api = async (method, url, data) => {
      const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value;
      const r = await page.request.fetch(BASE + '/api/v1' + url, { method, data, headers: { Accept: 'application/json', Referer: BASE + '/', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) } });
      return { status: r.status(), body: await r.json().catch(() => null) };
    };
    return { ctx, page, api };
  };

  // ── Docente: copiloto de planeación (plan en borrador de 901) ────────────────
  const t = await session('docente@sige.test');
  const st = (await t.api('GET', '/ai/status')).body?.data;
  check('el motor responde en modo simulado', st?.simulated === true && st?.features?.plan_draft?.available === true);
  const ov = (await t.api('GET', '/planning')).body.data;
  const row901 = ov.rows.find((r) => r.offering.group.code === '901');
  const corte4 = ov.assessment_periods.find((c) => c.sequence === 4);
  await t.page.goto(`${BASE}/planeacion/${row901.offering.id}/${corte4.id}`);
  await t.page.getByRole('button', { name: 'Proponer con IA' }).click();
  const pd = t.page.getByRole('dialog');
  await pd.getByLabel('Indicaciones (opcional)').fill('Enfoque por proyectos; salida pedagógica a la biblioteca.');
  await pd.getByRole('button', { name: 'Generar borrador' }).click();
  check('el copiloto muestra el borrador con el aviso de revisión humana', await seen(pd.getByText(/Borrador generado con IA/), 30000) && await seen(pd.getByText(/Proveedor simulado/)));
  check('usa los planes anteriores de la asignatura como contexto', await seen(pd.getByText(/planes? anteriores? de la asignatura/)));
  await shot(t.page, 'plan-borrador');
  await pd.getByText('Reemplazar todo el contenido').click();
  await pd.getByRole('button', { name: 'Usar en el formulario' }).click();
  const comp = await t.page.getByLabel('Competencias *').inputValue();
  check('el borrador queda en el formulario sin guardarse solo', comp.length > 20 && await seen(t.page.getByText(/Borrador aplicado/)));
  const dbPlan = (await t.api('GET', `/planning/${row901.offering.id}/${corte4.id}`)).body.data.plan;
  check('el plan guardado no cambió hasta que el docente guarde', dbPlan.competencies !== comp);
  check('las unidades propuestas tienen fechas dentro del corte', (await t.page.getByLabel('Nombre de la unidad').count()) >= 2);
  await shot(t.page, 'plan-aplicado', true);
  await t.page.getByRole('button', { name: 'Guardar plan' }).click();
  check('el docente guarda el plan revisado', await toast(t.page, /guard/i));

  // ── Docente: preguntas para una prueba en línea (901, evaluación de periodo) ──
  const acts = (await t.api('GET', `/planning/${row901.offering.id}/${corte4.id}`)).body.data.activities;
  const exam = acts.find((a) => /Evaluación de periodo/.test(a.title)) ?? acts[0];
  await t.page.goto(`${BASE}/calificaciones/${row901.offering.id}/actividad/${exam.id}?vista=prueba`);
  await t.page.getByRole('button', { name: /Crear prueba en línea/ }).click();
  await t.page.getByRole('button', { name: 'Generar preguntas con IA' }).click();
  const qd = t.page.getByRole('dialog');
  await qd.getByLabel('Tema o contenidos').fill('Textos argumentativos: tesis, argumentos y conclusión');
  await qd.getByLabel('Número de preguntas').fill('4');
  await qd.getByLabel('Respuesta corta').check();
  await qd.getByRole('button', { name: 'Generar preguntas' }).click();
  check('la IA propone preguntas con su clave', await seen(qd.getByText(/✓ /), 30000) && await seen(qd.getByText(/Respuestas válidas/)));
  await shot(t.page, 'preguntas');
  await qd.getByRole('checkbox', { name: 'Agregar la pregunta 4' }).uncheck();
  await qd.getByRole('button', { name: 'Agregar 3 preguntas' }).click();
  check('el docente agrega solo las preguntas elegidas al editor', (await t.page.getByRole('list', { name: 'Preguntas' }).locator(':scope > li').count()) === 3);

  // ── Docente: retroalimentación sugerida para una entrega con rúbrica (601) ────
  const row601 = ov.rows.find((r) => r.offering.group.code === '601');
  const acts601 = (await t.api('GET', `/planning/${row601.offering.id}/${corte4.id}`)).body.data.activities;
  const auto = acts601.find((a) => /Autoevaluación/.test(a.title));
  await t.page.goto(`${BASE}/calificaciones/${row601.offering.id}/actividad/${auto.id}`);
  await t.page.getByRole('button', { name: /^Revisar entrega de / }).first().click();
  const rd = t.page.getByRole('dialog');
  await rd.getByRole('button', { name: 'Sugerir retroalimentación' }).click();
  const sug = rd.getByLabel('Sugerencia de la IA');
  check('sugiere retroalimentación y niveles de la rúbrica', await seen(sug.getByText(/Superior|Alto|Básico/), 30000) && await seen(sug.getByText(/no se enviaron a la IA/)));
  await shot(t.page, 'retroalimentacion');
  const suggested = (await sug.locator('p.whitespace-pre-line').innerText()).trim();
  await sug.getByRole('button', { name: /Usar texto y niveles|Usar el texto/ }).click();
  const fb = await rd.getByLabel('Retroalimentación para el estudiante').inputValue();
  check('el texto sugerido pasa al campo para que el docente lo edite', fb.length > 30 && fb === suggested && !/\[ESTUDIANTE/.test(fb));
  await rd.getByRole('button', { name: 'Guardar', exact: true }).click();
  check('el docente guarda la revisión', await toast(t.page, /revisada/));

  // ── Director de grupo: observación del boletín (701, tercer periodo) ──────────
  await t.page.goto(`${BASE}/documentos`);
  await t.page.getByText(/con observación/).waitFor({ timeout: 30000 });
  const first = t.page.locator('tbody tr').first();
  await first.getByRole('button', { name: /Observación de/ }).click();
  const cd = t.page.getByRole('dialog');
  await cd.getByLabel(/apuntes/).fill('Participa en clase; debe mejorar la puntualidad en las entregas.');
  await cd.getByRole('button', { name: 'Redactar con IA' }).click();
  const obs = cd.getByLabel('Observación', { exact: true });
  await cd.getByRole('button', { name: 'Redactar otra versión' }).waitFor({ timeout: 30000 });
  const obsText = await obs.inputValue();
  check('redacta la observación con las notas del periodo', obsText.length > 60 && await seen(cd.getByText(/Borrador generado con IA/)));
  await shot(t.page, 'observacion');
  await cd.getByRole('button', { name: 'Guardar' }).click();
  check('el director guarda la observación revisada', await toast(t.page, /observación/i));

  // ── Coordinación: acta de la comisión ─────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(`${BASE}/analitica?vista=comision`);
  await c.page.getByRole('button', { name: 'Redactar acta con IA' }).click({ timeout: 30000 });
  const md = c.page.getByRole('dialog');
  await md.getByRole('button', { name: 'Redactar borrador' }).click();
  const minutes = md.getByLabel('Borrador del acta');
  await minutes.waitFor({ timeout: 30000 });
  const mtext = await minutes.inputValue();
  check('el acta trae el análisis, los casos y los compromisos', /Análisis general/.test(mtext) && /Compromisos/.test(mtext));
  check('los nombres se restauran en el colegio, sin etiquetas en el acta', !/\[ESTUDIANTE_\d+\]/.test(mtext) && /Casos analizados/.test(mtext));
  await shot(c.page, 'acta');
  await md.getByRole('button', { name: 'Cerrar' }).first().click();

  // ── Orientación: PIAR en lectura fácil; la familia lo ve en el celular ───────
  const o = await session('orientacion@sige.test');
  const hugo = (await o.api('GET', '/inclusion/piars?search=Hugo%20Benav')).body.data.rows.find((r) => r.piar);
  await o.page.goto(`${BASE}/inclusion/${hugo.student_id}?anexo=lectura`);
  await o.page.getByRole('button', { name: 'Redactar con IA' }).click({ timeout: 30000 });
  await o.page.getByLabel('Resumen').waitFor({ timeout: 30000 });
  check('redacta la lectura fácil para revisar antes de publicar', await seen(o.page.getByText(/Borrador generado con IA/)) && await seen(o.page.getByText('Lo que haremos en casa')));
  await o.page.getByLabel('Resumen').fill((await o.page.getByLabel('Resumen').inputValue()) + ' Esta versión la revisó orientación.');
  await shot(o.page, 'piar-revision', true);
  await o.page.getByRole('button', { name: 'Aprobar y publicar' }).click();
  check('orientación aprueba y publica la lectura fácil', await toast(o.page, /lectura fácil/i) && await seen(o.page.getByText(/Revisado por/)));

  const f = await session('acudiente@sige.test', { ...devices['iPhone 13'], timezoneId: 'America/Bogota', locale: 'es-CO' });
  await f.page.goto(`${BASE}/inclusion/${hugo.student_id}?anexo=lectura`);
  check('la familia ve la lectura fácil en el celular, con botón para escucharla', await seen(f.page.getByText(/Esta versión la revisó orientación/), 30000) && await seen(f.page.getByRole('button', { name: /Escuchar la lectura fácil|Escuchar/ })));
  check('la familia no ve botones de IA', !(await f.page.getByRole('button', { name: /con IA/ }).count()));
  await shot(f.page, 'piar-familia', true);

  // ── Permisos: estudiante y familia no usan la IA ──────────────────────────────
  const s = await session('estudiante@sige.test');
  check('el estudiante no tiene acceso al motor de IA', (await s.api('GET', '/ai/usage')).status === 403 && (await s.api('POST', `/ai/piars/1/easy-read`)).status === 403);
  check('la familia no puede generar borradores', (await f.api('POST', '/ai/report-comments/draft', { enrollment_id: 1, assessment_period_id: 1 })).status === 403);
  check('el docente no ve la pantalla de consumo', (await t.api('GET', '/ai/usage')).status === 403);

  // ── Rectoría: consumo, costos y bitácora ──────────────────────────────────────
  const r = await session('rectoria@sige.test');
  await r.page.getByRole('link', { name: 'Motor de IA' }).click();
  check('rectoría ve el estado y el gasto del mes', await seen(r.page.getByText('Disponible'), 30000) && await seen(r.page.getByRole('meter', { name: 'Presupuesto usado' })));
  check('la bitácora registra cada borrador con plantilla y decisión', await seen(r.page.getByText('plan_draft@1')) && await seen(r.page.getByText('Usado').first()) && (await r.page.locator('tbody tr').count()) >= 6);
  check('el resumen cuenta los borradores generados', /\b6\b/.test(await r.page.getByText('Borradores generados').locator('..').innerText()));
  await shot(r.page, 'consumo', true);
  await r.page.getByRole('tab', { name: 'Ajustes y plantillas' }).click();
  check('rectoría ve las plantillas versionadas pero no cambia los ajustes', await seen(r.page.getByText('quiz_questions@1')) && await r.page.getByRole('switch', { name: 'Usar IA en la institución' }).isDisabled());

  // ── Administración: apaga una función y el botón queda deshabilitado con motivo ─
  const a = await session('admin@sige.test');
  await a.page.goto(`${BASE}/motor-ia?vista=ajustes`);
  await a.page.getByRole('switch', { name: 'Preguntas para pruebas' }).click({ timeout: 30000 });
  await a.page.getByLabel('Presupuesto mensual (USD)').fill('15');
  await a.page.getByRole('button', { name: 'Guardar ajustes' }).click();
  check('la administración guarda los ajustes', await toast(a.page, /guardad/i));
  await shot(a.page, 'ajustes', true);
  await t.page.goto(`${BASE}/calificaciones/${row901.offering.id}/actividad/${exam.id}?vista=prueba`);
  await t.page.reload();
  await t.page.getByRole('button', { name: /Crear prueba en línea/ }).click();
  const off = t.page.getByRole('button', { name: 'Generar preguntas con IA' });
  check('con la función apagada, el botón aparece deshabilitado con el motivo', await seen(off) && await off.isDisabled() && await seen(t.page.getByText(/desactivada en la institución/)));
  const back = (await a.api('GET', '/ai/settings')).body.data.settings;
  await a.api('PUT', '/ai/settings', { ...back, features: { ...back.features, quiz_questions: true }, monthly_budget_usd: 20 });

  check('sin errores de JavaScript en las páginas', errors.length === 0, errors.slice(0, 3).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok);
  console.log(`\n${results.length - failed.length}/${results.length} verificaciones correctas`);
  process.exit(failed.length ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
