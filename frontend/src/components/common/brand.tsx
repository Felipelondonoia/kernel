import { cn } from '@/lib/utils'

/**
 * Logo de Kernel Aula según la guía de marca. Cada versión tiene su tamaño mínimo:
 * - Horizontal con símbolos: 330 px o más de ancho.
 * - Versión pequeña (sin símbolos): 170 px o más de ancho; la marca sola, de 40 a 96 px.
 * - Ícono de una órbita: menos de 40 px.
 * Sobre fondo oscuro se usa la versión negativa (letras blancas). No cambiar colores ni deformar.
 */
const SRC = {
  horizontal: ['/brand/kernel-aula-logo-horizontal.svg', '/brand/kernel-aula-logo-horizontal-dark.svg'],
  small: ['/brand/kernel-aula-logo-small.svg', '/brand/kernel-aula-logo-small-dark.svg'],
  mark: ['/brand/kernel-aula-mark-mid.svg', '/brand/kernel-aula-mark-mid-dark.svg'],
} as const

/** Logo con nombre. Cambia solo a la versión negativa en modo oscuro (o siempre, con `onDark`). */
export function BrandLogo({ variant = 'small', onDark = false, className }: { variant?: 'horizontal' | 'small'; onDark?: boolean; className?: string }) {
  const [light, dark] = SRC[variant]
  if (onDark) return <img src={dark} alt="Kernel Aula" className={cn('h-auto', className)} />
  return (
    <>
      <img src={light} alt="Kernel Aula" className={cn('h-auto dark:hidden', className)} />
      <img src={dark} alt="Kernel Aula" className={cn('hidden h-auto dark:block', className)} />
    </>
  )
}

/** La marca sola (átomo). De 40 px en adelante, sin símbolos; debajo de 40 px, el ícono de una órbita. */
export function BrandMark({ size = 40, symbols = false, onDark = false, className }: { size?: number; symbols?: boolean; onDark?: boolean; className?: string }) {
  if (size < 40) return <img src="/brand/kernel-aula-app-icon.svg" alt="Kernel Aula" width={size} height={size} className={cn('shrink-0', className)} />
  if (symbols) return <img src={onDark ? '/brand/kernel-aula-mark-negative.svg' : '/brand/kernel-aula-mark.svg'} alt="Kernel Aula" width={size} height={size} className={cn('shrink-0', className)} />
  const [light, dark] = SRC.mark
  if (onDark) return <img src={dark} alt="Kernel Aula" width={size} height={size} className={cn('shrink-0', className)} />
  return (
    <>
      <img src={light} alt="Kernel Aula" width={size} height={size} className={cn('shrink-0 dark:hidden', className)} />
      <img src={dark} alt="Kernel Aula" width={size} height={size} className={cn('hidden shrink-0 dark:block', className)} />
    </>
  )
}
