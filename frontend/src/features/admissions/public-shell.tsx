import type { ReactNode } from 'react'
import { GraduationCap } from 'lucide-react'

/** Marco de las páginas públicas de inscripción (sin sesión). */
export function PublicShell({ institution, children }: { institution?: string; children: ReactNode }) {
  return (
    <div className="bg-muted/40 min-h-svh px-4 py-6 sm:py-10">
      <div className="mx-auto w-full max-w-2xl space-y-4">
        <div className="flex items-center gap-2 text-lg font-semibold">
          <GraduationCap className="text-primary" /> <span>{institution ?? 'Kernel Aula'}</span>
        </div>
        {children}
        <p className="text-muted-foreground text-center text-xs">Kernel Aula · Sus datos se tratan según la Ley 1581 de 2012.</p>
      </div>
    </div>
  )
}
