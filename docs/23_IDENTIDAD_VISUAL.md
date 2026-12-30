# Identidad visual (guía de logo v4)

La interfaz usa la marca Kernel Aula: logo, colores y tipografía de la guía de logo v4.

## Logo

Archivos en `frontend/public/brand/` (vectoriales, sacados de la guía sin cambiar colores ni proporciones):

| Archivo | Uso |
|---|---|
| `kernel-aula-logo-horizontal(-dark).svg` | Horizontal con símbolos (330 px o más de ancho). Pantalla de ingreso. |
| `kernel-aula-logo-small(-dark).svg` | Versión pequeña, sin símbolos (170 px o más). Menú lateral y páginas públicas. |
| `kernel-aula-mark.svg` / `kernel-aula-mark-negative.svg` | Átomo con símbolos (96 px o más), sobre fondo claro u oscuro. |
| `kernel-aula-mark-mid(-dark).svg` | Átomo sin símbolos (40 a 96 px). |
| `kernel-aula-app-icon.svg` | Ícono de una órbita (menos de 40 px). Favicon y menú contraído. |

Las versiones `-dark` llevan las letras y el asta de la K en blanco para el modo oscuro. En el código se usan los componentes `BrandLogo` y `BrandMark` (`src/components/common/brand.tsx`), que eligen solos la versión clara u oscura y respetan los tamaños mínimos.

## Colores

| Nombre | Hex | En la interfaz |
|---|---|---|
| Noche | `#120B3A` | Texto principal; fondo del modo oscuro, del menú oscuro y del panel de ingreso |
| Violeta | `#7A2BFF` | Botones, enlaces, foco y elemento activo (color `primary`) |
| Magenta | `#E61FFF` | Logo |
| Fucsia | `#FF1F7A` | Base del color de error (oscurecido a `oklch(0.56 0.22 8)` para que el texto sea legible) |
| Naranja | `#FF7A00` | Base del color de alerta (oscurecido a `oklch(0.58 0.15 50)`) |
| Amarillo | `#FFD60A` | Solo sobre fondo oscuro (logo) |
| Cian | `#00B8FF` | Gráficas |
| Verde | `#00D084` | Base del color de éxito (oscurecido a `oklch(0.53 0.13 158)`) |

En modo oscuro los tonos son más claros, como indica la guía. Todos los colores de texto cumplen contraste AA (4,5:1) sobre su fondo.

Las gráficas usan, en este orden, violeta, verde, cian, naranja y fucsia, en tonos validados para que se distingan también con daltonismo, en modo claro y oscuro. Los niveles de desempeño usan una rampa de violetas, de claro a oscuro.

Los tokens están en `frontend/src/index.css` (variables `--brand-*` y los tokens de shadcn/ui).

## Tipografía

Outfit (licencia OFL), incluida en el proyecto con `@fontsource/outfit` (pesos 400, 500, 600 y 700), sin depender de servicios externos.

## Color institucional

El color que cada institución configura se sigue usando en los documentos que emite (certificados, constancias). La interfaz de la plataforma usa siempre los colores de Kernel Aula.
