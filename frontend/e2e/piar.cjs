// Validación en navegador del módulo Inclusión (PIAR) (datos ficticios del seeder demo).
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `piar-${name}.png`), fullPage });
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

  // ── Docente: solo escribe el diagnóstico ─────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Inclusión (PIAR)' }).click();
  await t.page.waitForURL(/\/inclusion$/);
  check('el docente ve sus estudiantes con y sin PIAR', await seen(t.page.getByText('Sin PIAR')) && await seen(t.page.getByText('En revisión')));
  await shot(t.page, 'lista-docente');
  const list = (await t.api('GET', '/inclusion/piars')).body.data;
  const free = list.rows.filter((r) => !r.piar && r.group === '701');
  const target = free[0];
  await t.page.getByLabel('Buscar estudiante').fill(target.name);
  await t.page.getByRole('link', { name: target.name }).click();
  await t.page.waitForURL(new RegExp(`/inclusion/${target.student_id}`));
  const box = t.page.getByLabel('Diagnóstico', { exact: true });
  await box.waitFor();
  check('el formulario no tiene campos de los anexos (solo el diagnóstico)', (await t.page.locator('textarea').count()) === 1 && (await t.page.getByLabel(/Barreras|Ajustes/).count()) === 0);
  await box.fill('Trastorno por déficit de atención con hiperactividad, tipo combinado (F90.0), con dislexia. Se descarta autismo.');
  check('reconoce el diagnóstico mientras se escribe', await seen(t.page.getByText('La plataforma reconoce:')) && await seen(t.page.getByText(/Trastorno por déficit de atención/).nth(1)));
  check('ignora lo que el diagnóstico descarta (autismo)', (await t.page.locator('[data-slot="badge"]', { hasText: 'espectro autista' }).count()) === 0);
  await t.page.getByLabel(/Quién emite/).fill('Neuropediatría, IPS Demo');
  await shot(t.page, 'diagnostico');
  await t.page.getByRole('button', { name: /Generar el PIAR/ }).click();
  check('genera el PIAR y lo deja en revisión', await toast(t.page, /PIAR generado/) && await seen(t.page.getByText('En revisión')));
  check('el Anexo 1 trae los datos del estudiante y la familia', await seen(t.page.getByText('Entorno familiar')) && await seen(t.page.getByText(target.name).nth(1)));
  await shot(t.page, 'anexo1', true);
  await t.page.getByRole('tab', { name: /Anexo 2/ }).click();
  check('el Anexo 2 trae barreras, ajustes y la tabla por asignatura', await seen(t.page.getByText('Barreras identificadas')) && await seen(t.page.getByText('Objetivos y ajustes por asignatura')));
  check('incluye ajustes propios del área (Inglés)', await seen(t.page.getByRole('row').filter({ hasText: 'Inglés' }).getByRole('listitem')));
  await shot(t.page, 'anexo2', true);
  await t.page.getByRole('tab', { name: /Anexo 3/ }).click();
  check('el Anexo 3 trae los compromisos y los participantes', await seen(t.page.getByText('La familia')) && await seen(t.page.getByText('Docente que reporta')));
  await shot(t.page, 'anexo3', true);
  const dl = t.page.waitForEvent('download');
  await t.page.getByRole('button', { name: /Descargar PDF/ }).click();
  const file = await dl;
  const pdfPath = path.join(require('node:os').tmpdir(), 'piar-e2e.pdf');
  await file.saveAs(pdfPath);
  check('descarga el PIAR en PDF', require('node:fs').readFileSync(pdfPath).subarray(0, 4).toString() === '%PDF');
  check('el docente no puede aprobar', (await t.page.getByRole('button', { name: 'Aprobar' }).count()) === 0);

  // Diagnóstico que no se reconoce: se elige la categoría.
  await t.page.goto(BASE + `/inclusion/${free[1].student_id}`);
  await t.page.getByLabel('Diagnóstico', { exact: true }).fill('Condición en estudio por el especialista');
  check('si no lo reconoce, pide elegir la categoría', await seen(t.page.getByText(/Elija la categoría/)) && await t.page.getByRole('button', { name: /Generar el PIAR/ }).isDisabled());
  await shot(t.page, 'categoria');

  // ── Orientación: revisa y aprueba ────────────────────────────────────
  const o = await session('orientacion@sige.test');
  await o.page.goto(BASE + '/inclusion');
  check('orientación ve los indicadores', await seen(o.page.getByText('Sin confirmar por la familia')));
  await o.page.getByRole('combobox', { name: 'Estado' }).click();
  await o.page.getByRole('option', { name: 'En revisión' }).click();
  check('filtra los PIAR en revisión', await seen(o.page.getByRole('link', { name: target.name })));
  await shot(o.page, 'lista-orientacion');
  await o.page.getByRole('link', { name: target.name }).click();
  check('orientación ve el diagnóstico completo', await seen(o.page.getByText(/tipo combinado \(F90.0\)/)));
  await o.page.getByRole('button', { name: 'Devolver' }).click();
  check('devolver exige escribir qué corregir', await o.page.getByRole('dialog').getByRole('button', { name: 'Devolver' }).isDisabled());
  await o.page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();
  await o.page.getByRole('button', { name: 'Aprobar' }).click();
  await o.page.getByRole('dialog').getByRole('button', { name: 'Aprobar' }).click();
  check('aprueba y muestra los ajustes que aplica la plataforma', await toast(o.page, /PIAR aprobado/) && await seen(o.page.getByText(/Ajustes que ya aplica la plataforma/)));
  await shot(o.page, 'aprobado');

  // ── Docente: aviso, marca en la planilla y diagnóstico reservado ─────
  const notes = (await t.api('GET', '/notifications')).body.data;
  check('el docente recibe el aviso de aprobación', JSON.stringify(notes).includes('PIAR aprobado'));
  const offerings = (await t.api('GET', '/gradebook/offerings')).body.data;
  const o701 = (offerings.offerings ?? offerings).find((x) => x.group?.code === '701');
  await t.page.goto(BASE + `/calificaciones/${o701.id}`);
  const row = t.page.getByRole('row').filter({ hasText: target.name.split(' ')[0] }).filter({ hasText: 'PIAR' });
  check('la planilla marca «PIAR» junto al estudiante', await seen(row));
  await shot(t.page, 'planilla');
  const tea = (await o.api('GET', '/inclusion/piars?status=approved')).body.data.rows.find((r) => r.group === '901');
  const teaForTeacher = (await t.api('GET', `/inclusion/students/${tea.student_id}`)).body.data;
  check('otro docente ve la categoría pero no el texto del diagnóstico', teaForTeacher.piar.diagnosis === null && teaForTeacher.piar.categories.length > 0);

  // ── Estudiante: ajustes en sus actividades ───────────────────────────
  const s = await session('estudiante@sige.test');
  const me = (await s.api('GET', '/my-activities')).body.data;
  const quiz = me.activities.find((a) => a.kind === 'quiz');
  const stu = (await o.api('GET', '/inclusion/piars?search=' + encodeURIComponent('Paola Benav'))).body.data.rows[0];
  const gen = await o.api('POST', `/inclusion/students/${stu.student_id}`, { diagnosis: 'Baja visión (H54.2) y TDAH.', has_medical_support: true });
  await o.api('POST', `/inclusion/piars/${gen.body.data.piar.id}/review`, { decision: 'approve' });
  await s.page.goto(BASE + `/mis-actividades/${quiz.id}`);
  check('la actividad muestra los ajustes de su PIAR', await seen(s.page.getByText('Ajustes de su PIAR')));
  check('la prueba suma el tiempo adicional', await seen(s.page.getByText(/minutos adicionales de su PIAR/)));
  check('la actividad se ve con letra más grande', (await s.page.locator('[data-large-text]').count()) === 1);
  await s.page.getByRole('button', { name: 'Iniciar prueba' }).click();
  check('cada pregunta tiene lectura en voz alta', await seen(s.page.getByRole('button', { name: /Escuchar la pregunta 1/ })));
  await shot(s.page, 'estudiante-prueba');
  check('el estudiante no entra a la lista de PIAR', (await s.api('GET', '/inclusion/piars')).status === 403);

  // ── Familia: confirma el acta (celular) ──────────────────────────────
  const f = await session('acudiente@sige.test', { ...devices['iPhone 13'] });
  await f.page.goto(BASE + '/inclusion');
  const famRow = f.page.getByRole('link').filter({ hasText: 'Hugo' });
  check('la familia ve el PIAR de su hijo', await seen(famRow) && await seen(f.page.getByText('Falta la familia')));
  await famRow.first().click();
  check('la familia ve el diagnóstico de su hijo', await seen(f.page.getByText(/Hipoacusia neurosensorial/)));
  await shot(f.page, 'familia', true);
  await f.page.getByRole('button', { name: /Conozco y acepto/ }).click();
  check('confirma que conoce y acepta el PIAR', await toast(f.page, /Quedó registrado/) && await seen(f.page.getByText(/Familia confirmó/)));
  check('la familia no puede cambiar el diagnóstico', (await f.page.getByRole('button', { name: /Cambiar el diagnóstico/ }).count()) === 0);
  const hugo = (await f.api('GET', '/inclusion/piars')).body.data.rows.find((r) => r.name.includes('Hugo'));
  await f.page.goto(BASE + `/estudiantes/${hugo.student_id}?tab=piar`);
  check('la ficha del estudiante tiene la pestaña PIAR', await seen(f.page.getByRole('link', { name: /Abrir el PIAR/ })));
  const other = (await f.api('GET', `/inclusion/students/${tea.student_id}`)).status;
  check('la familia no ve el PIAR de otros estudiantes', other === 403);

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const ok = results.filter((r) => r[1]).length;
  console.log(`${ok}/${results.length} verificaciones`);
  process.exit(ok === results.length ? 0 : 1);
})();
