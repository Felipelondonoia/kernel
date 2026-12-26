// Validación en navegador del módulo Documentos y certificados (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'docs-e2e-'));

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok, extra = '') => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ` (${extra})` : '')); };
  const errors = [];
  const shot = (page, name) => page.screenshot({ path: path.join(OUT, `documentos-${name}.png`) });
  const pdfText = (file) => execFileSync('pdftotext', ['-layout', file, '-']).toString();
  const pdfPages = (file) => Number(/Pages:\s+(\d+)/.exec(execFileSync('pdfinfo', [file]).toString())[1]);
  const pdfShot = (file, name) => execFileSync('pdftoppm', ['-r', '110', '-png', '-f', '1', '-l', '1', '-singlefile', file, path.join(OUT, `documentos-${name}`)]);

  const session = async (email, viewport = { width: 1440, height: 950 }) => {
    const ctx = await browser.newContext({ viewport, deviceScaleFactor: 1, acceptDownloads: true });
    const page = await ctx.newPage();
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.waitForURL(/dashboard/);
    const api = async (method, url, data) => {
      const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value;
      const r = await page.request.fetch(BASE + '/api/v1' + url, { method, data, headers: { Accept: 'application/json', Referer: BASE + '/', ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}) } });
      const ct = r.headers()['content-type'] ?? '';
      return { status: r.status(), body: ct.includes('json') ? await r.json() : await r.body() };
    };
    return { ctx, page, api };
  };
  const toast = async (page, re) => { await page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 15000 }); return true; };
  const choose = async (page, label, option) => { await page.getByLabel(label, { exact: true }).click(); await page.getByRole('option', { name: option }).first().click(); };
  const download = async (page, trigger, name) => {
    const [dl] = await Promise.all([page.waitForEvent('download', { timeout: 30000 }), trigger()]);
    const file = path.join(TMP, name);
    await dl.saveAs(file);
    return file;
  };

  // ── Director de grupo: observaciones ──────────────────────────────────
  const t = await session('docente@sige.test');
  await t.page.getByRole('link', { name: 'Documentos', exact: true }).click();
  await t.page.getByRole('heading', { name: 'Documentos y certificados' }).waitFor();
  await t.page.getByText(/con observación/).waitFor();
  check('el director ve su grupo sin pestañas de emisión ni registro',
    !(await t.page.getByRole('tab', { name: 'Registro' }).count()) && !(await t.page.getByRole('button', { name: /Emitir boletines|Volver a emitir/ }).count()));
  check('su grupo y el último corte cerrado quedan seleccionados', /701 · Tercer periodo/.test(await t.page.locator('[data-slot="card-title"]').first().innerText()));
  await choose(t.page, 'Corte', /Cuarto periodo/);
  await t.page.getByText(/0 de 30 con observación/).waitFor();
  const firstRow = t.page.locator('tbody tr').first();
  const studentName = (await firstRow.locator('a').first().innerText()).trim();
  await firstRow.getByRole('button', { name: /Observación de/ }).click();
  await t.page.getByRole('dialog').getByLabel('Observación', { exact: true }).fill('Cerró el año con muy buena disposición. Se recomienda leer durante las vacaciones.');
  await shot(t.page, 'observacion');
  await t.page.getByRole('button', { name: 'Guardar' }).click();
  await toast(t.page, 'Observación guardada.');
  await t.page.getByText(/1 de 30 con observación/).waitFor();
  check('el director guarda la observación del cuarto corte', true, studentName);
  // Chromium sin interfaz no tiene visor de PDF: la pestaña nueva lo descarga en lugar de mostrarlo.
  const popupPdf = new Promise((resolve) => t.ctx.once('page', (np) => np.once('download', (d) => resolve(d.suggestedFilename()))));
  await firstRow.getByRole('button', { name: /Vista previa/ }).click();
  const popupFile = await Promise.race([popupPdf, new Promise((r) => setTimeout(() => r(null), 15000))]);
  check('la vista previa abre el PDF en una pestaña nueva', /\.pdf$/.test(popupFile ?? ''), popupFile ?? 'sin PDF');
  const enr = (await t.api('GET', '/documents/options')).body.data.groups[0].id;
  const st = (await t.api('GET', `/documents/report-cards?group_id=${enr}&assessment_period_id=4`)).body.data.students[0];
  const prev = await t.api('GET', `/documents/report-cards/preview?enrollment_id=${st.enrollment_id}&assessment_period_id=4`);
  const prevFile = path.join(TMP, 'preview.pdf'); fs.writeFileSync(prevFile, prev.body);
  const prevText = pdfText(prevFile);
  check('la vista previa es el boletín final con marca «sin validez» y la observación', /Boletín final/.test(prevText) && /VISTA PREVIA/.test(prevText) && /muy buena disposición/.test(prevText) && pdfPages(prevFile) === 1);
  check('el director no puede emitir', (await t.api('POST', '/documents/report-cards', { group_id: enr, assessment_period_id: 3 })).status === 403);

  // ── Secretaría: boletines del grupo ───────────────────────────────────
  const s = await session('secretaria@sige.test');
  await s.page.goto(BASE + '/documentos');
  await choose(s.page, 'Grupo', /^601/);
  await s.page.getByText(/30 de 30 boletines emitidos/).waitFor();
  check('el grupo 601 tiene los 30 boletines del tercer corte emitidos', true);
  await shot(s.page, 'boletines');
  const before = (await s.api('GET', '/documents?type=report_card&status=valid')).body.meta.total;
  await s.page.getByRole('button', { name: 'Volver a emitir' }).click();
  await s.page.getByRole('dialog').getByText('quedarán anulados y reemplazados').waitFor();
  await s.page.getByRole('dialog').getByRole('button', { name: 'Emitir' }).click();
  await toast(s.page, 'Se emitieron 30 boletines.');
  const after = (await s.api('GET', '/documents?type=report_card&status=valid')).body.meta.total;
  const revokedNow = (await s.api('GET', '/documents?type=report_card&status=revoked')).body;
  check('al volver a emitir, los anteriores quedan anulados y reemplazados', after === before && revokedNow.meta.total === 30 && /^Reemplazado por BOL-/.test(revokedNow.data[0].revoke_reason), `${before}→${after}`);
  const groupFile = await download(s.page, () => s.page.getByRole('button', { name: 'PDF del grupo' }).click(), 'grupo.pdf');
  const groupText = pdfText(groupFile);
  check('el PDF del grupo trae una hoja por estudiante con QR y código', pdfPages(groupFile) === 30 && (groupText.match(/Verifique este boletín/g) || []).length === 30, `${pdfPages(groupFile)} hojas`);
  pdfShot(groupFile, 'boletin-pdf');
  const codeInPdf = /Código\s+([A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4})/.exec(groupText)[1];

  // ── Secretaría: certificados ──────────────────────────────────────────
  await s.page.getByRole('tab', { name: 'Certificados' }).click();
  await s.page.getByLabel('Buscar estudiante').fill('Paola');
  await s.page.getByRole('option').first().click();
  await s.page.getByRole('radio', { name: /Certificado de notas/ }).click();
  await s.page.getByLabel('Con destino a (opcional)').fill('Colegio de destino');
  await s.page.getByRole('button', { name: 'Emitir documento' }).click();
  await toast(s.page, /Documento CER-2026-\d+ emitido/);
  await shot(s.page, 'certificados');
  const certFile = await download(s.page, () => s.page.getByRole('button', { name: 'Descargar PDF' }).click(), 'cert.pdf');
  const certText = pdfText(certFile);
  check('el certificado de notas sale parcial (año sin terminar) con los periodos cerrados', /Certificado parcial de notas/.test(certText) && /P3/.test(certText) && !/P4/.test(certText));
  pdfShot(certFile, 'certificado-pdf');

  // ── Registro y anulación (rectoría) ───────────────────────────────────
  check('secretaría no puede anular', (await s.api('POST', `/documents/${revokedNow.data[0].id}/revoke`, { reason: 'Prueba de permisos' })).status === 403);
  const r = await session('rectoria@sige.test');
  await r.page.goto(BASE + '/documentos?tab=registro');
  await r.page.getByLabel('Buscar documentos').fill('CON-2026');
  await r.page.getByLabel('Buscar documentos').press('Enter');
  await r.page.getByRole('button', { name: /^Anular CON-2026-/ }).first().waitFor();
  const conNumber = (await r.page.locator('tbody tr').first().locator('td').first().locator('div').first().innerText()).trim();
  const conCode = (await r.page.locator('tbody tr').first().locator('.font-mono').innerText()).trim();
  await r.page.getByRole('button', { name: `Anular ${conNumber}` }).click();
  await r.page.getByLabel('Motivo').fill('Se emitió con un destino equivocado.');
  await r.page.getByRole('dialog').getByRole('button', { name: 'Anular' }).click();
  await toast(r.page, `Documento ${conNumber} anulado.`);
  await r.page.locator('tbody tr').first().getByText('Anulado').waitFor();
  check('rectoría anula un documento con motivo', true, conNumber);
  await shot(r.page, 'registro');

  // ── Verificación pública ──────────────────────────────────────────────
  const pub = await browser.newContext({ viewport: { width: 430, height: 900 } });
  const pp = await pub.newPage();
  pp.on('pageerror', (e) => errors.push(e.message));
  await pp.goto(`${BASE}/verificar/${codeInPdf}`);
  await pp.getByText('Documento auténtico y vigente').waitFor();
  check('el código impreso en el boletín verifica como auténtico sin iniciar sesión', await pp.getByText(/\*\*\*\*/).isVisible());
  check('la verificación no muestra notas', !(await pp.getByText(/Matemáticas|Desempeño/).count()));
  await pp.screenshot({ path: path.join(OUT, 'documentos-verificacion.png') });
  await pp.goto(`${BASE}/verificar/${conCode}`);
  await pp.getByText('Documento anulado').waitFor();
  check('el documento anulado aparece como anulado', true);
  await pp.goto(`${BASE}/verificar/${revokedNow.data[0].verification_code}`);
  await pp.getByText(/Reemplazado por BOL-/).waitFor();
  check('el boletín reemplazado indica cuál lo reemplaza', true);

  // ── Acudiente ─────────────────────────────────────────────────────────
  const g = await session('acudiente@sige.test');
  const kids = (await g.api('GET', '/students')).body.data;
  const kid = kids.find((k) => k.full_name.includes('Paola')) ?? kids[0];
  await g.page.goto(`${BASE}/estudiantes/${kid.id}?tab=documentos`);
  await g.page.getByText(/Boletín Tercer periodo/).waitFor();
  const own = (await g.api('GET', `/students/${kid.id}/documents`)).body.data;
  check('el acudiente ve los documentos vigentes de su hija', own.length >= 2 && own.every((d) => d.status === 'valid' && d.issued_by === null), `${own.length}`);
  await shot(g.page, 'acudiente');
  const kidFile = await download(g.page, () => g.page.getByRole('button', { name: 'PDF' }).first().click(), 'kid.pdf');
  check('el acudiente descarga el boletín', fs.readFileSync(kidFile).subarray(0, 4).toString() === '%PDF');
  const foreign = revokedNow.data.find((d) => d.student.id !== kid.id) ?? revokedNow.data[0];
  const foreignValid = (await s.api('GET', `/students/${foreign.student.id}/documents`)).body.data.find((d) => d.status === 'valid');
  check('el acudiente no descarga documentos de otros estudiantes', (await g.api('GET', `/documents/${foreignValid.id}/pdf`)).status === 403);
  check('el acudiente no accede al registro', (await g.api('GET', '/documents')).status === 403);
  check('sin errores de JavaScript en la página', errors.length === 0, errors.slice(0, 2).join(' | '));

  await browser.close();
  const failed = results.filter(([, ok]) => !ok).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
