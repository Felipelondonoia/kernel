import type { ReactNode } from 'react'
import { Loader2, ShieldCheck, Sparkles } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { useAiFeature } from './api'
import type { AiFeature } from './types'

/**
 * Botón de IA. No se muestra a quien no tiene permiso; si la función no está disponible
 * (sin llave, desactivada o sin presupuesto) aparece deshabilitado con el motivo.
 */
export function AiButton({ feature, onClick, pending, children, size = 'sm', variant = 'outline', className }: {
  feature: AiFeature; onClick: () => void; pending?: boolean; children: ReactNode
  size?: 'sm' | 'default'; variant?: 'outline' | 'default' | 'secondary'; className?: string
}) {
  const f = useAiFeature(feature)
  if (!f) return null
  const reason = !f.loading && !f.available ? f.message : null
  return (
    <span className={cn('inline-flex flex-col items-start gap-1', className)}>
      <Button type="button" size={size} variant={variant} onClick={onClick} disabled={f.loading || !f.available || pending} title={reason ?? undefined}>
        {pending ? <Loader2 className="animate-spin" /> : <Sparkles />} {children}
      </Button>
      {reason && <span className="text-muted-foreground max-w-xs text-xs">{reason}</span>}
    </span>
  )
}

/** Aviso que acompaña todo borrador generado. */
export function AiNotice({ className, simulated }: { className?: string; simulated?: boolean }) {
  return (
    <div role="note" className={cn('flex gap-2 rounded-lg border border-violet-200 bg-violet-50 p-3 text-sm text-violet-950 dark:border-violet-900 dark:bg-violet-950/40 dark:text-violet-100', className)}>
      <Sparkles className="mt-0.5 size-4 shrink-0" aria-hidden />
      <div className="space-y-1">
        <p><strong>Borrador generado con IA.</strong> Revíselo y edítelo: nada se guarda hasta que usted lo apruebe.</p>
        <p className="flex items-center gap-1 text-xs opacity-80"><ShieldCheck className="size-3.5" aria-hidden /> Los nombres y documentos de los estudiantes no se enviaron a la IA.</p>
        {simulated && <p className="text-xs font-medium">Proveedor simulado (entorno de pruebas): el texto es de ejemplo.</p>}
      </div>
    </div>
  )
}

export const AI_STEPS = 'La IA tarda entre 10 y 60 segundos en redactar el borrador.'
