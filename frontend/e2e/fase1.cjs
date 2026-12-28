const { chromium } = require('playwright');
const path = require('node:path');
const OUT = process.env.E2E_OUT ?? path.resolve(__dirname, '../../docs/evidencias');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const log = (...a) => console.log(...a);

(async () => {
  const browser = await chromium.launch();
  const results = [];
  const check = (name, ok) => { results.push([name, ok]); log((ok ? 'PASS ' : 'FAIL ') + name); };

  // --- Administrador institucional ---
  let ctx = await browser.newContext({ viewport: { width: 1366, height: 860 }, deviceScaleFactor: 2 });
  let page = await ctx.newPage();
  const consoleErrors = [];
  page.on('console', m => { if (m.type() === 'error') consoleErrors.push(m.text()); });

  await page.goto('http://localhost:5173/usuarios');
  await page.waitForURL('**/login');
  check('ruta protegida redirige a /login', page.url().endsWith('/login'));
  await page.screenshot({ path: `${OUT}/01-login.png` });

  await page.fill('#email', 'admin@sige.test');
  await page.fill('#password', 'incorrecta');
  await page.click('button:has-text("Ingresar")');
  await page.getByRole('alert').waitFor();
  check('credenciales inválidas muestran error del backend', (await page.getByRole('alert').textContent()).includes('credenciales'));

  await page.fill('#password', PASS);
  await page.click('button:has-text("Ingresar")');
  await page.waitForURL('**/usuarios');
  check('login por cookie vuelve a la ruta solicitada', page.url().endsWith('/usuarios'));
  const cookies = await ctx.cookies();
  const session = cookies.find(c => c.name.endsWith('session'));
  check('cookie de sesión HttpOnly', !!session && session.httpOnly);
  check('sin token en localStorage', (await page.evaluate(() => JSON.stringify(localStorage))).indexOf('token') === -1);

  // La demo tiene cientos de cuentas (familias, docentes, estudiantes): se busca en vez de esperar la primera página.
  await page.getByLabel('Buscar usuarios').fill('Demo');
  await page.getByText('Rectoría Demo').waitFor();
  await page.screenshot({ path: `${OUT}/03-usuarios.png` });

  // Crear usuario desde la interfaz
  await page.click('button:has-text("Nuevo usuario")');
  await page.fill('#name', 'Usuario Creado E2E');
  await page.fill('#email', `e2e.${Date.now()}@sige.test`);
  await page.fill('#password', 'Segura12345');
  await page.fill('#password_confirmation', 'Segura12345');
  await page.getByRole('checkbox', { name: 'Secretaría académica', exact: true }).click();
  await page.screenshot({ path: `${OUT}/04-nuevo-usuario.png` });
  await page.click('button:has-text("Crear usuario")');
  await page.getByText('Usuario creado', { exact: true }).waitFor();
  await page.getByLabel('Buscar usuarios').fill('Usuario Creado E2E');
  await page.getByText('Usuario Creado E2E').waitFor();
  check('crear usuario con rol desde la UI', true);

  // Intentar asignar rol con permisos que el admin no posee
  const row = page.getByRole('row', { name: /Usuario Creado E2E/ });
  await row.getByRole('button', { name: /Acciones/ }).click();
  await page.getByRole('menuitem', { name: 'Roles' }).click();
  await page.getByRole('checkbox', { name: /^Coordinador académico/ }).click();
  await page.click('button:has-text("Guardar roles")');

  const toast = page.getByText(/No puede otorgar permisos que usted no posee/);
  await toast.waitFor();
  check('backend bloquea escalamiento de privilegios y la UI lo informa', true);
  await page.screenshot({ path: `${OUT}/05-escalamiento-bloqueado.png` });
  await page.keyboard.press('Escape');

  await page.goto('http://localhost:5173/dashboard');
  await page.getByText('Usuarios activos', { exact: true }).waitFor();
  await page.waitForTimeout(600);
  await page.screenshot({ path: `${OUT}/02-dashboard-admin.png` });
  check('dashboard admin con widgets reales', await page.getByText('Operaciones auditadas por día').isVisible());

  await page.goto('http://localhost:5173/roles/6');
  await page.getByText('Vista de solo lectura').waitFor();
  await page.screenshot({ path: `${OUT}/06-rol-solo-lectura.png`, fullPage: false });
  check('admin ve rol de sistema en solo lectura', true);

  await page.goto('http://localhost:5173/auditoria');
  await page.getByText('Usuario creado', { exact: true }).first().waitFor();
  await page.getByRole('button', { name: 'Ver detalle' }).first().click();
  await page.screenshot({ path: `${OUT}/07-auditoria.png` });
  check('auditoría registra la creación', true);
  check('sin errores de consola inesperados', consoleErrors.filter(e => !e.includes('403') && !e.includes('422') && !e.includes('401')).length === 0);
  if (consoleErrors.length) log('console:', consoleErrors);

  // Cerrar sesión
  await page.getByRole('button', { name: 'Menú de usuario' }).click();
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await page.waitForURL('**/login');
  await page.locator('#email').waitFor({ timeout: 5000 }).catch(() => {});
  check('logout vuelve al formulario de ingreso', await page.locator('#email').isVisible());
  check('logout invalida la sesión', (await (await page.request.get('http://localhost:5173/api/v1/auth/me', { headers: { Accept: 'application/json' } })).status()) === 401);
  await ctx.close();

  // --- Docente en móvil ---
  const { devices } = require('playwright');
  ctx = await browser.newContext({ ...devices['Pixel 7'] });
  page = await ctx.newPage();
  await page.goto('http://localhost:5173/login');
  await page.fill('#email', 'docente@sige.test');
  await page.fill('#password', PASS);
  await page.click('button:has-text("Ingresar")');
  await page.getByText('Mi cuenta').waitFor();
  await page.screenshot({ path: `${OUT}/08-docente-movil.png` });
  check('docente solo recibe widget propio', !(await page.getByText('Usuarios activos', { exact: true }).isVisible()));
  await page.getByRole('button', { name: 'Abrir menú' }).click();
  await page.waitForTimeout(300);
  const navText = await page.getByRole('navigation', { name: 'Menú principal' }).last().textContent();
  check('menú del docente sin opciones administrativas', !navText.includes('Usuarios') && !navText.includes('Auditoría'));
  await page.screenshot({ path: `${OUT}/09-docente-menu-movil.png` });
  await page.keyboard.press('Escape');
  await page.goto('http://localhost:5173/usuarios');
  await page.getByText('Acceso no autorizado').waitFor();
  const api = await page.request.get('http://localhost:5173/api/v1/users', { headers: { Accept: 'application/json', Referer: 'http://localhost:5173/' } });
  check('API rechaza al docente (403) aunque fuerce la URL', api.status() === 403);
  const noScroll = await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  check('sin scroll horizontal en móvil', noScroll);
  await ctx.close();

  await browser.close();
  const failed = results.filter(r => !r[1]).length;
  log(`\n${results.length - failed}/${results.length} verificaciones correctas`);
  process.exit(failed ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
