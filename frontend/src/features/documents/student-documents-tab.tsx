import { Download } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { downloadPdf, useStudentDocuments } from './api'

/** Pestaña «Documentos» de la ficha: boletines y certificados emitidos. El acudiente ve solo los vigentes. */
export function StudentDocumentsTab({ studentId }: { studentId: number }) {
  const query = useStudentDocuments(studentId)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-32" />
  if (query.data.length === 0) return <Card><EmptyState title="Sin documentos emitidos" description="Aquí aparecen los boletines y certificados del estudiante cuando la institución los emite." /></Card>

  return (
    <Card className="gap-0 py-0">
      <ul className="divide-y">
        {query.data.map((d) => (
          <li key={d.id} className="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
            <div className="min-w-48 flex-1">
              <div className="font-medium">{d.title}</div>
              <div className="text-muted-foreground text-xs">{d.number} · {formatDateTime(d.issued_at)} · verificación {d.verification_code}</div>
            </div>
            {d.status === 'revoked' && <Badge variant="destructive" title={d.revoke_reason ?? undefined}>Anulado</Badge>}
            <Button size="sm" variant="outline" onClick={() => downloadPdf(`/documents/${d.id}/pdf`, `${d.number}.pdf`).catch((err) => toast.error(errorText(err)))}>
              <Download /> PDF
            </Button>
          </li>
        ))}
      </ul>
    </Card>
  )
}
