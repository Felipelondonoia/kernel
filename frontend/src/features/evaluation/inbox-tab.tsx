import { Link } from 'react-router'
import { ClipboardCheck, FileInput } from 'lucide-react'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { useInbox } from './api'
import { formatDate } from './logic'

/** Bandeja del docente: actividades con entregas o pruebas y cuántas esperan revisión. */
export function InboxTab() {
  const inbox = useInbox(true)
  if (inbox.isError) return <ErrorState error={inbox.error} onRetry={() => inbox.refetch()} />
  if (!inbox.data) return <Skeleton className="h-64 w-full" />
  const { activities, counts } = inbox.data
  if (!activities.length) {
    return <Card><EmptyState title="Aún no hay actividades en línea" description="En la planilla, abra el menú de una actividad y elija «Evaluar» para recibir entregas o crear una prueba en línea." /></Card>
  }
  return (
    <div className="space-y-3">
      <p className="text-muted-foreground text-sm">{counts.pending_review > 0 ? `${counts.pending_review} entrega(s) o respuesta(s) esperan su revisión.` : 'No tiene entregas pendientes de revisión.'}</p>
      <Card className="py-0">
        <CardContent className="p-0">
          <table className="w-full text-sm" aria-label="Actividades en línea">
            <thead className="bg-muted/60 text-left">
              <tr>
                <th scope="col" className="px-4 py-2 font-medium">Actividad</th>
                <th scope="col" className="hidden px-3 py-2 font-medium md:table-cell">Asignatura</th>
                <th scope="col" className="hidden px-3 py-2 font-medium lg:table-cell">Fecha</th>
                <th scope="col" className="px-3 py-2 font-medium">Recibidas</th>
                <th scope="col" className="px-3 py-2 font-medium">Por revisar</th>
              </tr>
            </thead>
            <tbody>
              {activities.map((a) => (
                <tr key={a.id} className="border-t">
                  <td className="px-4 py-2">
                    <Link to={`/calificaciones/${a.offering_id}/actividad/${a.id}`} className="inline-flex items-center gap-2 font-medium hover:underline">
                      {a.kind === 'quiz' ? <ClipboardCheck className="text-muted-foreground size-4" aria-label="Prueba en línea" /> : <FileInput className="text-muted-foreground size-4" aria-label="Entregas" />}
                      {a.title}
                    </Link>
                    <div className="text-muted-foreground text-xs md:hidden">{a.subject} · {a.group}</div>
                    {a.kind === 'quiz' && !a.published && <Badge variant="secondary" className="ml-6">Borrador</Badge>}
                  </td>
                  <td className="hidden px-3 py-2 md:table-cell">{a.subject} · {a.group} <span className="text-muted-foreground">· {a.assessment_period}</span></td>
                  <td className="text-muted-foreground hidden px-3 py-2 lg:table-cell">{a.kind === 'quiz' ? (a.due ? `cierra ${formatDate(a.due, true)}` : '—') : formatDate(a.due)}</td>
                  <td className="px-3 py-2 tabular-nums">{a.received} / {a.students}</td>
                  <td className="px-3 py-2">{a.pending_review > 0 ? <Badge>{a.pending_review}</Badge> : <span className="text-muted-foreground">—</span>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </CardContent>
      </Card>
    </div>
  )
}
