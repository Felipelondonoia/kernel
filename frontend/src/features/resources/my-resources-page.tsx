import { Download, ExternalLink } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { downloadShared, useMyResources } from './api'
import { FORMAT, formatDay, formatSize } from './logic'
import { FormatIcon } from './parts'

/** Recursos que los docentes publicaron para el estudiante, por asignatura. */
export function MyResourcesPage() {
  const query = useMyResources()
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  return (
    <div className="space-y-5">
      <PageHeader title="Mis recursos" description="Guías, lecturas, videos y materiales que sus docentes publicaron para su grupo." />
      {query.data.length === 0 && <Card><EmptyState title="Aún no hay recursos" description="Cuando sus docentes publiquen materiales para su grupo, aparecerán aquí." /></Card>}
      {query.data.map((g) => (
        <section key={g.subject} className="space-y-2" aria-label={g.subject}>
          <h2 className="text-muted-foreground text-sm font-medium">{g.subject}</h2>
          <ul className="grid gap-3 md:grid-cols-2">
            {g.items.map((it) => (
              <li key={it.share_id}>
                <Card className="h-full">
                  <CardContent className="flex h-full items-start gap-3">
                    <span className="bg-muted flex size-9 shrink-0 items-center justify-center rounded-lg" title={FORMAT[it.format].label}><FormatIcon format={it.format} /></span>
                    <div className="min-w-0 flex-1 space-y-1">
                      <p className="font-medium">{it.title}</p>
                      {it.note && <p className="bg-primary/5 rounded-md px-2 py-1 text-sm">{it.note}</p>}
                      {it.description && <p className="text-muted-foreground line-clamp-2 text-sm">{it.description}</p>}
                      <p className="text-muted-foreground text-xs">{it.teacher} · {formatDay(it.at)}{it.size ? ` · ${formatSize(it.size)}` : ''}</p>
                    </div>
                    {it.kind === 'link' && it.url ? (
                      <Button variant="outline" size="sm" asChild><a href={it.url} target="_blank" rel="noopener noreferrer"><ExternalLink /> Abrir</a></Button>
                    ) : (
                      <Button variant="outline" size="sm" onClick={() => downloadShared(it.share_id, it.file_name ?? it.title).catch((e) => toast.error(errorText(e, 'No fue posible descargar.')))}><Download /> Descargar</Button>
                    )}
                  </CardContent>
                </Card>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  )
}
