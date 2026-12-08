const { chromium } = require('playwright');
const PASS = process.env.SEED_DEMO_PASSWORD ?? 'SigeDemo2026';
const BASE = 'http://localhost:5173';

async function caption(page, text) {
  await page.evaluate((t) => {
    let el = document.getElementById('__demo_caption');
    if (!el) {
      el = document.createElement('div');
      el.id = '__demo_caption';
      Object.assign(el.style, {
        position: 'fixed', left: '50%', bottom: '24px', transform: 'translateX(-50%)', zIndex: 99999,
        background: 'rgba(15,23,42,.92)', color: '#fff', padding: '12px 22px', borderRadius: '10px',
        font: '600 17px/1.35 system-ui, sans-serif', maxWidth: '82%', textAlign: 'center',
        boxShadow: '0 8px 30px rgba(0,0,0,.35)', pointerEvents: 'none',
      });
      document.body.appendChild(el);
    }
    el.textContent = t;
  }, text);
}
const wait = (p, ms) => p.waitForTimeout(ms);
async function type(page, sel, text) { await page.locator(sel).pressSequentially(text, { delay: 45 }); }
async function step(page, text, ms = 2600) { await caption(page, text); await wait(page, ms); }

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 760 }, recordVideo: { dir: process.env.DEMO_OUT ?? 'demo-video', size: { width: 1280, height: 760 } } });
  const page = await ctx.newPage();

  // 1. Acceso
  await page.goto(BASE + '/usuarios');
  await page.waitForURL('**/login');
  await step(page, '1 · Intentar abrir /usuarios sin sesión redirige al inicio de sesión', 3000);
  await type(page, '#email', 'admin@sige.test');
  await type(page, '#password', 'incorrecta');
  await page.click('button:has-text("Ingresar")');
  await page.getByRole('alert').first().waitFor();
  await step(page, 'Credenciales inválidas: mensaje genérico del backend (no revela si el correo existe)', 3200);
  await page.fill('#password', '');
  await type(page, '#password', PASS);
  await step(page, 'Ingreso como Administrador institucional (cookie de sesión HttpOnly + CSRF)', 1800);
  await page.click('button:has-text("Ingresar")');
  await page.waitForURL('**/usuarios');
  await page.getByText('Rectoría Demo').waitFor();

  // 2. Usuarios
  await step(page, '2 · Vuelve a la ruta solicitada. Usuarios de su institución, paginados', 3000);
  await page.getByLabel('Buscar usuarios').pressSequentially('docen', { delay: 80 });
  await wait(page, 900);
  await step(page, 'Búsqueda y filtros resueltos en el servidor', 2200);
  await page.getByLabel('Buscar usuarios').fill('');
  await wait(page, 800);

  await step(page, 'Crear un usuario con React Hook Form + Zod (validación también en el backend)', 2200);
  await page.click('button:has-text("Nuevo usuario")');
  await wait(page, 500);
  await type(page, '#name', 'Laura Docente Ficticia');
  await type(page, '#email', 'laura.ficticia@sige.test');
  await type(page, '#password', 'Segura12345');
  await type(page, '#password_confirmation', 'Segura12345');
  await page.getByRole('checkbox', { name: 'Docente', exact: true }).click();
  await wait(page, 900);
  await page.click('button:has-text("Crear usuario")');
  await page.getByText('Laura Docente Ficticia').waitFor();
  await step(page, 'Usuario creado con rol Docente y registrado en la auditoría', 2800);

  // 3. Anti-escalamiento
  const row = page.getByRole('row', { name: /Laura Docente Ficticia/ });
  await row.getByRole('button', { name: /Acciones/ }).click();
  await page.getByRole('menuitem', { name: 'Roles' }).click();
  await wait(page, 600);
  await step(page, '3 · Intentar asignar “Coordinador académico”, que tiene permisos que el administrador no posee…', 2800);
  await page.getByRole('checkbox', { name: /^Coordinador académico/ }).click();
  await wait(page, 600);
  await page.click('button:has-text("Guardar roles")');
  await page.getByText(/No puede otorgar permisos que usted no posee/).waitFor();
  await step(page, '…el backend lo rechaza (403): nadie otorga permisos que no tiene', 3800);
  await page.keyboard.press('Escape');

  // 4. Dashboard
  await page.getByRole('link', { name: 'Dashboard' }).click();
  await page.getByText('Usuarios activos', { exact: true }).waitFor();
  await step(page, '4 · Dashboard con datos reales de la API, solo con los indicadores que el rol puede ver', 3800);
  await page.mouse.wheel(0, 400);
  await wait(page, 1500);
  await page.mouse.wheel(0, -400);

  // 5. Roles
  await page.getByRole('link', { name: 'Roles y permisos' }).click();
  await page.getByText('Coordinador académico').first().waitFor();
  await step(page, '5 · Roles: los de sistema no se desactivan; cada cambio se audita', 3000);
  await page.getByRole('link', { name: 'Docente' }).click();
  await page.getByText('Vista de solo lectura').waitFor();
  await step(page, 'Matriz de permisos por módulo (solo lectura: un administrador no edita roles de sistema)', 3200);
  await page.mouse.wheel(0, 500);
  await wait(page, 1600);

  // 6. Auditoría
  await page.getByRole('link', { name: 'Auditoría' }).click();
  await page.getByText('Usuario creado', { exact: true }).first().waitFor();
  await step(page, '6 · Bitácora inmutable: quién, qué, cuándo y desde qué IP', 2600);
  await page.getByRole('button', { name: 'Ver detalle' }).nth(1).click();
  await step(page, 'Valores antes y después (nunca se guardan contraseñas)', 3200);

  // 7. Modo oscuro + menú plegable + buscador
  await page.getByRole('button', { name: 'Cambiar tema' }).click();
  await step(page, '7 · Modo oscuro', 1800);
  await page.getByRole('button', { name: 'Plegar menú' }).click();
  await step(page, 'Menú lateral plegable', 1800);
  await page.getByRole('button', { name: 'Expandir menú' }).click();
  await page.getByLabel('Buscar módulo').pressSequentially('usu', { delay: 90 });
  await step(page, 'Buscador de módulos en la barra superior', 1800);
  await page.keyboard.press('Enter');
  await wait(page, 1200);
  await page.getByRole('button', { name: 'Cambiar tema' }).click();

  // 8. Docente
  await page.getByRole('button', { name: 'Menú de usuario' }).click();
  await wait(page, 600);
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click();
  await page.waitForURL('**/login');
  await step(page, '8 · Cerrar sesión y entrar como Docente', 1800);
  await type(page, '#email', 'docente@sige.test');
  await type(page, '#password', PASS);
  await page.click('button:has-text("Ingresar")');
  await page.getByText('Mi cuenta').waitFor();
  await step(page, 'El docente solo ve su información; el menú no muestra opciones administrativas', 3800);
  await page.goto(BASE + '/usuarios');
  await page.getByText('Acceso no autorizado').waitFor();
  await step(page, 'Si fuerza la URL: 403 en la interfaz… y también en la API (la autorización vive en Laravel)', 4200);
  await step(page, 'Kernel Aula · Fase 1: autenticación, roles y permisos, usuarios, auditoría y dashboard', 3200);

  const video = page.video();
  await ctx.close();
  await browser.close();
  console.log(await video.path());
})().catch((e) => { console.error(e); process.exit(1); });
