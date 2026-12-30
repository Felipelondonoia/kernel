import type { ReactNode } from 'react'
import { BrandLogo } from '@/components/common/brand'

/** Marco de las páginas públicas de inscripción (sin sesión). */
export function PublicShell({ institution, children }: { institution?: string; children: ReactNode }) {
  return (
    <div className="bg-background min-h-svh px-4 py-6 sm:py-10">
      <div className="mx-auto w-full max-w-2xl space-y-4">
        <div className="flex flex-wrap items-center gap-3">
          <BrandLogo className="w-[170px]" />
          {institution && <span className="border-l pl-3 text-lg font-semibold">{institution}</span>}
        </div>
        {children}
        <p className="text-muted-foreground text-center text-xs">Kernel Aula · Sus datos se tratan según la Ley 1581 de 2012.</p>
      </div>
    </div>
  )
}
