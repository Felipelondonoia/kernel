// Validación en navegador del módulo Docentes, Grupos, Asignaturas y Asignación docente.
// Requiere backend (php artisan serve) y frontend (npm run dev) activos y base recién sembrada.
const path = require('node:path');
const { chromium, devices } = require('playwright');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok) => { results.push([name, ok]); console.log((ok ? 'PASS ' : 'FAIL ') + name); };
  const login = async (page, email) => {
    await page.goto(BASE + '/login');
    await page.fill('#email', email); await page.fill('#password', PASS);
    await page.click('button:has-text("Ingresar")');
    await page.getByRole('heading', { name: /Hola/ }).waitFor();
  };

  // --- Coordinación académica ---
  let ctx = await browser.newContext({ viewport: { width: 1366, height: 860 }, deviceScaleFactor: 2 });
  let page = await ctx.newPage();
  const errors = []; page.on('pageerror', (e) => errors.push(e.message));
  await login(page, 'coordinacion@sige.test');
  await page.getByText('Asignaturas sin docente').waitFor();
  check('dashboard muestra asignaturas sin docente', (await page.getByText('Asignaturas sin docente').locator('..').locator('..').textContent()).includes('6'));
  await page.screenshot({ path: `${OUT}/10-dashboard-coordinacion.png` });

  await page.getByRole('link', { name: 'Grupos' }).click();
  await page.getByRole('link', { name: '602' }).waitFor();
  await page.getByText('Solo con asignaturas sin docente').click();
  await page.waitForTimeout(800);
  const rows = await page.locator('tbody tr').count();
  check('filtro de grupos con asignaturas sin docente (3 grupos)', rows === 3);
  await page.screenshot({ path: `${OUT}/11-grupos-pendientes.png` });

  await page.getByRole('link', { name: '602' }).click();
  await page.getByText('Grupo 602').waitFor();
  await page.getByRole('combobox', { name: 'Docente de Inglés' }).click();
  await page.getByRole('option', { name: /Camilo Herrera/ }).waitFor();
  await page.screenshot({ path: `${OUT}/12-asignar-docente.png` });
  await page.getByRole('option', { name: /Camilo Herrera/ }).click();
  await page.getByText('Camilo Herrera Duque asignado a Inglés').waitFor();
  const assignedOk = await page.waitForFunction(() => document.querySelector('[aria-label="Docente de Inglés"]')?.textContent?.includes('Camilo Herrera Duque'), null, { timeout: 5000 }).then(() => true, () => false);
  check('asigna docente habilitado desde el grupo', assignedOk);

  // Intentar asignar Educación artística: la única docente habilitada ya tiene 18 h + ... (validación de carga)
  await page.getByRole('combobox', { name: 'Docente de Educación artística' }).click();
  const diana = page.getByRole('option', { name: /Diana Cárdenas/ });
  await diana.waitFor();
  const dianaText = await diana.textContent();
  check('candidatos muestran carga y elegibilidad calculadas por el servidor', /h asignadas/.test(dianaText));
  await page.screenshot({ path: `${OUT}/13-candidatos-carga.png` });
  await page.keyboard.press('Escape');

  // Grupo 1101: Filosofía sin docente; Mauricio está al límite → opción deshabilitada con motivo
  await page.goto(BASE + '/grupos');
  await page.getByRole('link', { name: '1101' }).click();
  await page.getByText('Grupo 1101').waitFor();
  await page.getByRole('combobox', { name: 'Docente de Filosofía' }).click();
  const mauricio = page.getByRole('option', { name: /Mauricio Salazar/ });
  await mauricio.waitFor();
  check('docente sin cupo de horas aparece bloqueado con el motivo', (await mauricio.getAttribute('aria-disabled')) === 'true' && /carga máxima/.test(await mauricio.textContent()));
  await page.screenshot({ path: `${OUT}/14-docente-sin-cupo.png` });
  await page.keyboard.press('Escape');

  await page.getByRole('link', { name: 'Docentes' }).click();
  await page.getByText('Camilo Herrera Duque').waitFor();
  await page.screenshot({ path: `${OUT}/15-docentes.png` });
  await page.getByRole('link', { name: 'Camilo Herrera Duque' }).click();
  await page.waitForURL(/\/docentes\/\d+$/);
  await page.getByText('Carga académica', { exact: true }).waitFor();
  check('perfil docente refleja la nueva asignación (21 h)', (await page.locator('[role=meter]').first().getAttribute('aria-valuenow')) === '21');
  await page.screenshot({ path: `${OUT}/16-perfil-docente.png` });
  check('coordinación no ve botón de registrar docente', !(await page.goto(BASE + '/docentes').then(() => page.getByRole('button', { name: /Registrar docente/ }).isVisible())));
  check('sin errores de JavaScript', errors.length === 0);
  await ctx.close();

  // --- Administración: registrar docente con cuenta y crear grupo ---
  ctx = await browser.newContext({ viewport: { width: 1366, height: 860 }, deviceScaleFactor: 2 });
  page = await ctx.newPage();
  await login(page, 'admin@sige.test');
  await page.goto(BASE + '/docentes');
  await page.getByRole('button', { name: /Registrar docente/ }).click();
  await page.fill('#document_number', '99.555.001');
  await page.fill('#first_name', 'Valentina');
  await page.fill('#last_name', 'Ficticia');
  await page.fill('#employee_code', 'DOC-050');
  await page.getByRole('checkbox', { name: 'Inglés', exact: true }).click();
  await page.getByRole('checkbox', { name: 'Educación artística', exact: true }).click();
  await page.getByRole('checkbox', { name: /Crear cuenta de acceso/ }).click();
  await page.fill('#account_email', 'valentina.ficticia@sige.test');
  await page.fill('#account_password', 'Segura12345');
  await page.fill('#account_password_confirmation', 'Segura12345');
  await page.screenshot({ path: `${OUT}/17-registrar-docente.png` });
  await page.getByRole('button', { name: 'Registrar docente' }).last().click();
  await page.getByText('Docente registrado').waitFor();
  await page.getByRole('heading', { name: 'Valentina Ficticia' }).waitFor();
  check('registra docente con cuenta y abre su perfil', await page.getByText('valentina.ficticia@sige.test').isVisible());

  // Validación de documento duplicado desde la UI
  await page.goto(BASE + '/docentes');
  await page.getByRole('button', { name: /Registrar docente/ }).click();
  await page.fill('#document_number', '99555001');
  await page.fill('#first_name', 'Otra'); await page.fill('#last_name', 'Persona'); await page.fill('#employee_code', 'DOC-051');
  await page.getByRole('button', { name: 'Registrar docente' }).last().click();
  await page.locator('#document_number-error').waitFor();
  check('documento duplicado se rechaza en el campo correcto', /ya está en uso/.test(await page.locator('#document_number-error').textContent()));
  await page.keyboard.press('Escape');

  await page.goto(BASE + '/grupos');
  await page.getByRole('button', { name: /Nuevo grupo/ }).click();
  await page.getByRole('combobox', { name: 'Grado o nivel' }).click();
  await page.getByRole('option', { name: 'Sexto' }).click();
  await page.fill('#code', '603');
  await page.fill('#name', 'Sexto C');
  await page.getByRole('checkbox', { name: /^Matemáticas/ }).click();
  await page.getByRole('checkbox', { name: /^Inglés/ }).click();
  await page.getByRole('button', { name: 'Crear grupo' }).click();
  await page.getByText('Grupo 603 · Sexto C').waitFor();
  check('crea grupo con asignaturas y abre su detalle', (await page.locator('tbody tr').count()) === 2);
  await page.getByRole('combobox', { name: 'Docente de Inglés' }).click();
  await page.getByRole('option', { name: /Valentina Ficticia/ }).click();
  await page.getByText('Valentina Ficticia asignado a Inglés').waitFor();
  check('docente recién registrado se asigna en el grupo nuevo', true);
  await page.screenshot({ path: `${OUT}/18-grupo-nuevo.png` });
  await ctx.close();

  // --- Docente en teléfono: su carga académica ---
  ctx = await browser.newContext({ ...devices['Pixel 7'] });
  page = await ctx.newPage();
  await login(page, 'docente@sige.test');
  await page.getByText('Horas semanales').waitFor();
  await page.screenshot({ path: `${OUT}/19-docente-carga-movil.png` });
  await page.getByRole('button', { name: 'Abrir menú' }).click();
  await page.getByRole('link', { name: 'Mi carga académica' }).click();
  await page.waitForURL(/\/docentes\/\d+$/);
  await page.getByText('Carga académica', { exact: true }).waitFor();
  check('docente abre su propia carga desde el menú', await page.getByRole('heading', { name: 'Paula Restrepo Gil' }).isVisible());
  const other = await page.request.get(BASE + '/api/v1/teachers/1', { headers: { Accept: 'application/json', Referer: BASE + '/' } });
  check('docente no puede consultar el perfil de otro docente (403)', other.status() === 403);
  check('sin scroll horizontal en móvil', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  await page.screenshot({ path: `${OUT}/20-docente-perfil-movil.png`, fullPage: true });
  await ctx.close();

  await browser.close();
  const failed = results.filter((r) => !r[1]).length;
  console.log(`\n${results.length - failed}/${results.length} verificaciones correctas`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
