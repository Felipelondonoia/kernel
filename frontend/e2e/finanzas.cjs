// Validación en navegador del módulo Finanzas y cartera (datos ficticios del seeder demo).
// Requiere backend y frontend activos y base recién sembrada (php artisan migrate:fresh --seed).
const fs = require('node:fs');
const os = require('node:os');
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
  const shot = (page, name, fullPage = false) => page.screenshot({ path: path.join(OUT, `finanzas-${name}.png`), fullPage });
  const seen = (loc, timeout = 15000) => loc.first().waitFor({ timeout }).then(() => true, () => false);
  const toast = async (page, re) => page.locator('[data-sonner-toast]', { hasText: re }).first().waitFor({ timeout: 15000 }).then(() => true, () => false);
  const download = async (page, click) => { const [d] = await Promise.all([page.waitForEvent('download', { timeout: 20000 }), click()]); return d.suggestedFilename(); };
  const ctxOpts = { viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1, timezoneId: 'America/Bogota', locale: 'es-CO', acceptDownloads: true };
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

  // ── Familia (celular): ve el saldo vencido de Hugo, cómo pagar y el aviso ──
  const f = await session('acudiente@sige.test', { ...devices['iPhone 13'], timezoneId: 'America/Bogota', locale: 'es-CO' });
  await f.page.goto(BASE + '/estado-de-cuenta');
  await f.page.getByRole('heading', { name: 'Estado de cuenta' }).waitFor({ timeout: 45000 }).catch(() => f.page.reload());
  const hugo = f.page.locator('[data-slot="card"]', { hasText: 'Hugo' }).filter({ hasText: 'Referencia de pago' });
  const paola = f.page.locator('[data-slot="card"]', { hasText: 'Paola' }).filter({ hasText: 'Referencia de pago' });
  check('la familia ve el estado de cuenta de sus dos hijos', await seen(hugo) && await seen(paola));
  check('Hugo aparece con saldo vencido y recargo por mora', await seen(hugo.getByText('Saldo vencido', { exact: true }).nth(1)) && await seen(hugo.getByText(/de recargo por mora/)));
  check('Paola aparece al día', await seen(paola.getByText('Al día')));
  check('muestra cómo pagar y la referencia', await seen(f.page.getByText(/Banco Demostración/)) && await seen(hugo.getByText('20260002')));
  const notes = (await f.api('GET', '/notifications')).body;
  check('la familia recibió el recordatorio en la campana', JSON.stringify(notes ?? {}).includes('Saldo vencido'));
  await shot(f.page, 'familia', true);
  await paola.getByText(/Pagos y recibos/).click();
  const famReceipt = await download(f.page, () => paola.getByRole('button', { name: /Descargar recibo RC-2026-/ }).first().click()).catch(() => '');
  check('la familia descarga sus recibos desde el celular', famReceipt.endsWith('.pdf'), famReceipt);

  // ── Tesorería: tablero, cartera y Excel ─────────────────────────────
  const t = await session('tesoreria@sige.test');
  await t.page.goto(BASE + '/finanzas');
  check('tesorería ve el tablero de recaudo y cartera', await seen(t.page.getByText('Recaudo del mes'), 45000) && await seen(t.page.getByText('Cartera por edades')));
  check('recaudo por grado con porcentaje', await seen(t.page.getByRole('meter', { name: /Recaudo Sexto/ })));
  await shot(t.page, 'resumen', true);
  await t.page.getByRole('tab', { name: 'Cartera' }).click();
  const rows = t.page.locator('table tbody tr', { has: t.page.locator('a[href^="/finanzas/estudiantes/"]') });
  check('la cartera lista deudores por edades', await seen(rows) && (await rows.count()) > 10, String(await rows.count()));
  const xlsx = await download(t.page, () => t.page.getByRole('button', { name: 'Excel' }).click()).catch(() => '');
  check('descarga la cartera en Excel', xlsx.endsWith('.xlsx'), xlsx);
  await shot(t.page, 'cartera');

  // ── Cuenta de Hugo: pago de la cuota elegida, recibo y paz y salvo ──
  await t.page.getByRole('textbox', { name: 'Buscar estudiante' }).fill('Hugo');
  await t.page.getByRole('button', { name: /Hugo/ }).first().click();
  await t.page.getByRole('heading', { name: /Hugo/ }).waitFor({ timeout: 15000 });
  check('el buscador abre la cuenta del estudiante', t.page.url().includes('/finanzas/estudiantes/2'));
  check('muestra el descuento por hermanos', await seen(t.page.getByText('Descuento por hermanos')));
  check('sin paz y salvo mientras tenga saldo vencido', await t.page.getByRole('button', { name: 'Expedir paz y salvo' }).isDisabled());
  await t.page.getByRole('checkbox', { name: /Elegir Pensión noviembre/ }).click();
  await t.page.getByRole('button', { name: /Registrar pago \(1\)/ }).click();
  const dlg = t.page.getByRole('dialog');
  check('el pago se precarga con el saldo de la cuota (incluye recargo)', (await dlg.getByLabel('Valor').inputValue()) === '389.340');
  await dlg.getByRole('combobox', { name: 'Medio de pago' }).click();
  await t.page.getByRole('option', { name: 'Transferencia' }).click();
  await dlg.getByLabel('Referencia bancaria').fill('TRF-998877');
  await dlg.getByRole('button', { name: /^Registrar/ }).click();
  check('registra el pago y numera el recibo', await toast(t.page, /Recibo RC-2026-/));
  const number = (await t.page.locator('[data-sonner-toast]', { hasText: /Recibo RC-2026-/ }).first().innerText()).match(/RC-2026-\d+/)?.[0];
  const receipt = await download(t.page, () => t.page.getByRole('button', { name: `Descargar recibo ${number}` }).click()).catch(() => '');
  check('descarga el recibo en PDF', receipt === `recibo-${number}.pdf`, receipt);
  const pys = await download(t.page, () => t.page.getByRole('button', { name: 'Expedir paz y salvo' }).click()).catch(() => '');
  check('expide el paz y salvo con número PYS', pys.startsWith('PYS-'), pys);
  await shot(t.page, 'cuenta', true);

  // La familia ve el cambio.
  await f.page.reload();
  check('la familia ve a Hugo al día y su paz y salvo', await seen(hugo.getByText('Al día')) && await seen(hugo.getByRole('button', { name: /Paz y salvo PYS-/ })));

  // ── Deudor: abono, anulación con motivo y acuerdo de pago ───────────
  const port = (await t.api('GET', '/finance/portfolio?bucket=d60')).body.data.rows.find((r) => !r.in_plan);
  await t.page.goto(BASE + `/finanzas/estudiantes/${port.student_id}`);
  await t.page.getByRole('heading', { name: port.name.split(', ')[1] ? new RegExp(port.name.split(', ')[1].split(' ')[0]) : /./ }).waitFor({ timeout: 15000 });
  await t.page.getByRole('button', { name: /^Registrar pago/ }).click();
  await dlg.getByLabel('Valor').fill('100000');
  await dlg.getByRole('button', { name: /^Registrar/ }).click();
  check('registra un abono parcial a las cuotas más antiguas', await toast(t.page, /Recibo RC-2026-/));
  const partial = (await t.page.locator('[data-sonner-toast]', { hasText: /Recibo RC-2026-/ }).first().innerText()).match(/RC-2026-\d+/)?.[0];
  await t.page.getByRole('row', { name: new RegExp(partial) }).getByRole('button', { name: 'Anular', exact: true }).click();
  check('anular exige motivo', await dlg.getByRole('button', { name: 'Anular' }).isDisabled());
  await dlg.getByLabel('Motivo').fill('Se registró un valor equivocado');
  await dlg.getByRole('button', { name: 'Anular' }).click();
  check('anula el recibo', await toast(t.page, /anulado/));
  await t.page.getByRole('button', { name: 'Acuerdo de pago' }).click();
  await dlg.getByRole('button', { name: 'Crear acuerdo' }).click();
  check('crea un acuerdo de pago con las cuotas vencidas', await toast(t.page, /Acuerdo de pago creado/) && await seen(t.page.getByText(/Acuerdo de pago vigente/)));
  check('con acuerdo vigente no expide paz y salvo', await t.page.getByRole('button', { name: 'Expedir paz y salvo' }).isDisabled());

  // ── Conciliación bancaria ───────────────────────────────────────────
  await t.page.goto(BASE + '/finanzas?vista=conciliacion');
  check('muestra el extracto de diciembre con sugerencias', await seen(t.page.getByRole('heading', { name: 'extracto-diciembre-2026.csv' })) && await seen(t.page.getByText(/Sin referencia/)));
  await shot(t.page, 'conciliacion', true);
  await t.page.getByRole('button', { name: /Conciliar las \d+ sugeridas/ }).click();
  check('concilia las consignaciones con código del estudiante', await toast(t.page, /línea\(s\) conciliada\(s\)/));
  const csv = path.join(os.tmpdir(), 'extracto-e2e.csv');
  const code = (await t.api('GET', '/finance/portfolio?bucket=overdue')).body.data.rows.find((r) => !r.in_plan)?.code ?? '20260003';
  fs.writeFileSync(csv, `Fecha;Descripción;Referencia;Valor\n27/12/2026;CONSIGNACION;${code};100.000,00\n27/12/2026;GMF 4X1000;;-400\n`);
  await t.page.locator('input[type=file]').setInputFiles(csv);
  check('carga un extracto CSV con formato colombiano', await toast(t.page, /Extracto cargado: 1 abono/));
  check('sugiere el estudiante por la referencia', await seen(t.page.getByRole('button', { name: 'Conciliar', exact: true })));

  // ── Pagos y configuración ───────────────────────────────────────────
  await t.page.goto(BASE + '/finanzas?vista=pagos');
  check('lista los pagos del mes', await seen(t.page.getByText(/RC-2026-/)));
  const acc = await download(t.page, () => t.page.getByRole('button', { name: 'Exportar a contabilidad' }).click()).catch(() => '');
  check('exporta el recaudo para contabilidad', acc.startsWith('recaudo-') && acc.endsWith('.xlsx'), acc);
  await t.page.goto(BASE + '/finanzas?vista=configuracion');
  check('configuración muestra tarifas por grado', await seen(t.page.getByText('Tarifas por año')) && (await t.page.getByRole('textbox', { name: 'Valor por cuota' }).count()) >= 5);
  await t.page.getByLabel('Días de gracia').fill('7');
  await t.page.getByRole('button', { name: 'Guardar reglas' }).click();
  check('guarda las reglas de mora', await toast(t.page, /Reglas guardadas/));
  await shot(t.page, 'configuracion', true);

  // ── Permisos ─────────────────────────────────────────────────────────
  const r = await session('rectoria@sige.test');
  await r.page.goto(BASE + '/finanzas/estudiantes/2');
  check('rectoría consulta la cuenta sin botones de cobro', await seen(r.page.getByRole('heading', { name: /Hugo/ })) && (await r.page.getByRole('button', { name: /Registrar pago/ }).count()) === 0);
  check('rectoría no puede registrar pagos por la API', (await r.api('POST', '/finance/students/2/payments', { paid_on: '2026-12-01', amount: 1000, method: 'cash' })).status === 403);
  const d = await session('docente@sige.test');
  check('el docente no entra a finanzas', (await d.api('GET', '/finance/overview')).status === 403 && (await d.page.getByRole('link', { name: 'Finanzas y cartera' }).count()) === 0);
  check('la familia no ve cuentas ajenas', (await f.api('GET', `/finance/students/${port.student_id}`)).status === 403);

  check('sin errores de JavaScript', errors.length === 0, errors.join(' | '));
  await browser.close();
  const ok = results.filter((x) => x[1]).length;
  console.log(`${ok}/${results.length} verificaciones`);
  process.exit(ok === results.length ? 0 : 1);
})();
