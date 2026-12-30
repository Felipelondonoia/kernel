// Validación en navegador del módulo Recursos (datos ficticios del seeder demo).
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `recursos-${name}.png`), fullPage });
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

  // ── Docente: biblioteca ───────────────────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Recursos', exact: true }).click();
  const lib = t.page.getByRole('list', { name: 'Recursos' });
  check('la biblioteca muestra los recursos compartidos', await seen(lib.getByRole('link', { name: 'Guía: el texto argumentativo' })));
  const featured = lib.getByRole('listitem').filter({ hasText: 'Guía: el texto argumentativo' });
  check('el recurso destacado y su calificación se ven en la tarjeta', await seen(featured.getByText('Destacado')) && await seen(featured.getByRole('img', { name: /de 5 · 3 calificaciones/ })));
  check('el recurso retirado no aparece', !(await lib.getByText('Video promocional de una academia').count()));
  check('no ve los recursos privados de otros docentes ni de otras áreas', (await t.api('GET', '/resources')).body.data.rows.every((r) => r.visibility !== 'private' || r.is_mine));
  await shot(t.page, 'biblioteca');

  await t.page.getByRole('combobox', { name: 'Ordenar' }).click();
  await t.page.getByRole('option', { name: 'Mejor calificados' }).click();
  await t.page.waitForTimeout(600);
  const firstTitle = await lib.getByRole('listitem').first().getByRole('link').first().textContent();
  const top = (await t.api('GET', '/resources?sort=top')).body.data.rows[0].title;
  check('ordenar por mejor calificados', firstTitle === top, `${firstTitle}`);
  await t.page.getByRole('textbox', { name: 'Buscar recursos' }).fill('historia de colombia');
  await t.page.keyboard.press('Enter');
  await lib.getByRole('link', { name: 'Guía: el texto argumentativo' }).waitFor({ state: 'detached', timeout: 15000 }).catch(() => {});
  check('la búsqueda encuentra por tema (otra área, toda la institución)', await seen(lib.getByRole('link', { name: 'Línea de tiempo: independencia de Colombia' })) && !(await lib.getByRole('link', { name: 'Guía: el texto argumentativo' }).count()));

  // Aportar un archivo PDF.
  const tmp = path.join(os.tmpdir(), 'e2e-recurso.pdf');
  fs.writeFileSync(tmp, '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n');
  await t.page.getByRole('button', { name: 'Aportar recurso' }).first().click();
  const dlg = t.page.getByRole('dialog');
  await dlg.getByRole('button', { name: 'Publicar' }).click();
  check('valida título y archivo antes de enviar', await seen(dlg.getByText(/título de al menos 3/)) && await seen(dlg.getByText('Elija el archivo.')));
  await dlg.getByLabel('Título').fill('Taller de cohesión textual');
  await dlg.locator('#res-file').setInputFiles(tmp);
  await dlg.getByLabel('Temas').fill('cohesión, conectores');
  await dlg.getByRole('combobox', { name: 'Asignatura' }).click();
  await t.page.getByRole('option', { name: 'Lengua castellana' }).click();
  await shot(t.page, 'aportar');
  await dlg.getByRole('button', { name: 'Publicar' }).click();
  await toast(t.page, 'Recurso publicado');
  const mine = (await t.api('GET', '/resources?scope=mine')).body.data.rows;
  const created = mine.find((r) => r.title === 'Taller de cohesión textual');
  check('el recurso queda en «Mis aportes» con sus temas', !!created && created.tags.join(',') === 'cohesión,conectores' && created.format === 'document');

  // Detalle de un recurso de otro docente: descargar, calificar y publicar a un grupo.
  const other = (await t.api('GET', '/resources?search=laboratorio')).body.data.rows[0];
  await t.page.goto(`${BASE}/recursos/${other.id}`);
  const [download] = await Promise.all([t.page.waitForEvent('download'), t.page.getByRole('button', { name: 'Descargar' }).first().click()]);
  check('descarga el archivo con su nombre', download.suggestedFilename() === 'guia-celula.pdf');
  const usesAfter = (await t.api('GET', `/resources/${other.id}`)).body.data.uses;
  check('la descarga suma un uso', usesAfter === other.uses + 1, `${other.uses} → ${usesAfter}`);
  await t.page.getByRole('radio', { name: '5 estrellas' }).click();
  await t.page.getByLabel('Comentario (opcional)').fill('Muy completa para séptimo.');
  await t.page.getByRole('button', { name: 'Guardar calificación' }).click();
  await toast(t.page, 'Gracias por calificar');
  check('el comentario aparece en el detalle', await seen(t.page.getByRole('list', { name: 'Comentarios' }).getByText('Muy completa para séptimo.')));
  await t.page.getByRole('combobox', { name: 'Asignatura y grupo' }).click();
  await t.page.getByRole('option', { name: 'Lengua castellana · 601' }).click();
  await t.page.getByLabel('Indicación para los estudiantes').fill('Lectura de apoyo para la crónica científica.');
  await t.page.getByRole('button', { name: 'Publicar' }).click();
  await toast(t.page, 'sus estudiantes ya lo ven');
  check('la publicación aparece en la tarjeta', await seen(t.page.getByRole('list', { name: 'Publicado en' }).getByText('Lengua castellana · 601')));
  check('no se puede calificar un recurso propio', (await t.api('POST', `/resources/${created.id}/rate`, { stars: 5 })).status === 422);
  await shot(t.page, 'detalle', true);

  // Banco de preguntas.
  await t.page.goto(`${BASE}/recursos?vista=banco`);
  const bank = t.page.getByRole('list', { name: 'Preguntas del banco' });
  check('el banco muestra preguntas con su respuesta correcta', await seen(bank.getByText('¿Cuánto es 1/2 + 1/4?')) && await seen(bank.getByText(/3\/4 ✓/)));
  await t.page.getByRole('button', { name: 'Nueva pregunta' }).click();
  const qd = t.page.getByRole('dialog');
  await qd.getByLabel('Enunciado').fill('¿Qué conector expresa causa?');
  await qd.getByLabel('Opción 1', { exact: true }).fill('porque');
  await qd.getByLabel('Opción 2', { exact: true }).fill('sin embargo');
  await qd.getByLabel('Opción 3', { exact: true }).fill('además');
  await qd.getByLabel('Tema').fill('Conectores');
  await shot(t.page, 'pregunta');
  await qd.getByRole('button', { name: 'Guardar' }).click();
  await toast(t.page, 'Pregunta guardada');
  check('la nueva pregunta queda en el banco', await seen(bank.getByText('¿Qué conector expresa causa?')));
  check('no permite guardar la misma pregunta dos veces', (await t.api('POST', '/resources/questions', { type: 'single', prompt: '¿qué conector expresa causa? ', options: [{ text: 'porque', correct: true }, { text: 'sin embargo', correct: false }, { text: 'además', correct: false }], difficulty: 'medium', visibility: 'institution' })).body?.code === 'duplicate_question');
  await shot(t.page, 'banco');

  // Usar el banco en una prueba de Evaluar (601, sin intentos).
  const inbox = (await t.api('GET', '/evaluation/inbox')).body.data.activities;
  const quiz601 = inbox.find((a) => a.kind === 'quiz' && a.group === '601');
  const before = (await t.api('GET', `/evaluation/assessments/${quiz601.id}/quiz`)).body.data.quiz.questions_count;
  await t.page.goto(`${BASE}/calificaciones/${quiz601.offering_id}/actividad/${quiz601.id}?vista=prueba`);
  await t.page.getByRole('button', { name: 'Editar' }).click();
  await t.page.getByRole('button', { name: 'Agregar desde el banco' }).click();
  const pick = t.page.getByRole('dialog');
  await pick.getByRole('checkbox', { name: /Usar: ¿Qué conector expresa causa/ }).check();
  await pick.getByRole('checkbox', { name: /Usar: ¿Cuánto es 1\/2/ }).check();
  await shot(t.page, 'elegir-del-banco');
  await pick.getByRole('button', { name: 'Agregar 2 preguntas' }).click();
  await toast(t.page, '2 preguntas agregadas');
  check('las preguntas del banco aparecen en el editor', await seen(t.page.getByRole('textbox', { name: /Enunciado de la pregunta/ }).filter({ hasText: '¿Qué conector expresa causa?' })));
  await t.page.getByRole('button', { name: 'Guardar prueba' }).click();
  await toast(t.page, 'Prueba guardada');
  const afterCount = (await t.api('GET', `/evaluation/assessments/${quiz601.id}/quiz`)).body.data.quiz.questions_count;
  check('la prueba queda con las preguntas agregadas', afterCount === before + 2, `${before} → ${afterCount}`);

  // Guardar en el banco las preguntas de la prueba (sin duplicar).
  await t.page.getByRole('button', { name: 'Guardar en el banco' }).click();
  await t.page.getByRole('dialog').getByRole('button', { name: 'Guardar en el banco' }).click();
  check('guarda las preguntas nuevas y omite las que ya tenía', await toast(t.page, /guardada.* en el banco|ya estaban/));
  const dup = (await t.api('POST', `/resources/questions/from-quiz/${quiz601.id}`, { visibility: 'area', difficulty: 'medium' })).body.data;
  check('al repetir no duplica nada', dup.added === 0 && dup.skipped === afterCount, JSON.stringify(dup));

  // Planeación: recursos en las unidades con sugerencias.
  const ov = (await t.api('GET', '/planning')).body.data;
  const len901 = ov.rows.find((r) => r.offering.subject.name === 'Lengua castellana' && r.offering.group.code === '901').offering.id;
  const corte = ov.assessment_period?.id ?? 4;
  await t.page.goto(`${BASE}/planeacion/${len901}/${corte}`);
  const card = t.page.locator('[data-unit]').first();
  check('la unidad muestra los recursos enlazados', await seen(card.getByRole('link', { name: 'Guía: el texto argumentativo' })));
  await card.getByRole('button', { name: 'Agregar recurso' }).click();
  const sd = t.page.getByRole('dialog');
  check('sugiere recursos de la misma asignatura y grado', await seen(sd.getByText('Guía: el texto argumentativo')) && await seen(sd.getByRole('button', { name: 'Agregado' })));
  await sd.getByRole('textbox', { name: 'Buscar en la biblioteca' }).fill('independencia');
  await t.page.keyboard.press('Enter');
  await sd.getByRole('listitem').filter({ hasText: 'Línea de tiempo: independencia de Colombia' }).getByRole('button', { name: 'Agregar' }).click();
  await toast(t.page, 'quedó en la unidad');
  await shot(t.page, 'planeacion');
  await t.page.keyboard.press('Escape');
  check('el recurso buscado queda en la unidad', await seen(card.getByRole('link', { name: 'Línea de tiempo: independencia de Colombia' })));

  // ── Estudiante ────────────────────────────────────────────────────────
  const s = await session('estudiante@sige.test');
  await s.page.getByRole('link', { name: 'Mis recursos' }).click();
  const len = s.page.getByRole('region', { name: 'Lengua castellana' });
  check('el estudiante ve lo publicado para su grupo, con la indicación', await seen(len.getByText('Lectura de apoyo para la crónica científica.')) && await seen(len.getByText('Mapa de tipologías textuales')));
  const [sd2] = await Promise.all([s.page.waitForEvent('download'), len.getByRole('listitem').filter({ hasText: 'Mapa de tipologías textuales' }).getByRole('button', { name: 'Descargar' }).click()]);
  check('descarga el archivo publicado', sd2.suggestedFilename() === 'mapa-tipologias.png');
  check('el estudiante no entra a la biblioteca de docentes', (await s.api('GET', '/resources')).status === 403);
  check('el estudiante recibió el aviso de su docente', (await s.api('GET', '/notifications')).body?.data?.some?.((n) => n.title?.startsWith('Nuevo recurso')));
  await shot(s.page, 'estudiante');

  // ── Coordinación: curaduría ───────────────────────────────────────────
  const c = await session('coordinacion@sige.test');
  await c.page.goto(`${BASE}/recursos/${created.id}`);
  await c.page.getByRole('button', { name: 'Destacar' }).click();
  await toast(c.page, 'Recurso destacado');
  await c.page.getByRole('button', { name: 'Retirar' }).click();
  const rd = c.page.getByRole('dialog');
  await rd.getByLabel('Motivo').fill('Falta la fuente');
  await rd.getByRole('button', { name: 'Retirar' }).click();
  await toast(c.page, 'Retirado');
  check('el recurso queda retirado con el motivo', await seen(c.page.getByText('Motivo: Falta la fuente')));
  await shot(c.page, 'curaduria');
  await c.page.goto(`${BASE}/recursos`);
  await c.page.getByRole('radio', { name: 'Retirados' }).click();
  check('coordinación ve la lista de retirados', await seen(c.page.getByRole('list', { name: 'Recursos' }).getByRole('link', { name: 'Taller de cohesión textual' })));
  check('el autor recibe el aviso del retiro', (await t.api('GET', '/notifications')).body?.data?.some?.((n) => n.title === 'Coordinación retiró un aporte'));
  check('el docente ya no lo ve en la biblioteca general', !(await t.api('GET', '/resources')).body.data.rows.some((r) => r.id === created.id));

  // ── Acudiente ─────────────────────────────────────────────────────────
  const g = await session('acudiente@sige.test');
  check('el acudiente no accede a Recursos', (await g.api('GET', '/resources')).status === 403);
  await g.page.goto(`${BASE}/recursos`);
  check('la ruta muestra acceso no autorizado', await seen(g.page.getByText('Acceso no autorizado')));

  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));
  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
