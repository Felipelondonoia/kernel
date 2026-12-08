import { ChevronLeft, ChevronRight } from 'lucide-react'
import { Button } from '@/components/ui/button'
import type { PaginationMeta } from '@/types/api'

export function Pagination({ meta, onPageChange }: { meta: PaginationMeta | undefined; onPageChange: (page: number) => void }) {
  if (!meta || meta.total === 0) return null
  return (
    <div className="flex flex-col items-center justify-between gap-2 border-t px-4 py-3 text-sm sm:flex-row">
      <p className="text-muted-foreground">
        {meta.from}–{meta.to} de {meta.total}
      </p>
      <div className="flex items-center gap-2">
        <Button variant="outline" size="sm" disabled={meta.current_page <= 1} onClick={() => onPageChange(meta.current_page - 1)}>
          <ChevronLeft /> Anterior
        </Button>
        <span className="text-muted-foreground tabular-nums">
          {meta.current_page} / {meta.last_page}
        </span>
        <Button variant="outline" size="sm" disabled={meta.current_page >= meta.last_page} onClick={() => onPageChange(meta.current_page + 1)}>
          Siguiente <ChevronRight />
        </Button>
      </div>
    </div>
  )
}
