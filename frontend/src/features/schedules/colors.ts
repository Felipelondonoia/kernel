/**
 * Color estable por grupo (filas de docentes) y por asignatura (filas de grupos).
 * Tono determinista; luminosidad y croma vienen de tokens de tema (--cell-l, --cell-c),
 * así el mismo tono funciona en modo claro y oscuro.
 */
const HUES = [25, 55, 85, 130, 165, 195, 225, 255, 285, 315, 345, 105, 240, 10]

export function cellColor(seed: number): string {
  return `oklch(var(--cell-l) var(--cell-c) ${HUES[Math.abs(seed) % HUES.length]})`
}
