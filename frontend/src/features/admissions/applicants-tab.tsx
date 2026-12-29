import { useState } from 'react'
import { Link } from 'react-router'
import { ChevronRight, Search } from 'lucide-react'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useDebounce } from '@/hooks/use-debounce'
import { formatDateTime } from '@/lib/utils'
import { useApplicants } from './api'
import { APPLICANT_CLASS, APPLICANT_STATUS } from './logic'
import type { Overview } from './types'

const STATUS_OPTIONS = [{ value: 'all', label: 'Todos los estados' }, ...Object.entries(APPLICANT_STATUS).map(([value, label]) => ({ value, label }))]

/** Aspirantes nuevos: embudo y lista con el avance de documentos. */
export function ApplicantsTab({ o }: { o: Overview }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const [level, setLevel] = useState('all')
  const q = useDebounce(search.trim(), 300)
  const query = useApplicants({ search: q || undefined, status: status === 'all' ? undefined : status, level_id: level === 'all' ? undefined : level })
  const d = query.data
  const funnel: [string, number][] = d ? [
    ['Pre-inscritos', d.counts.total - (d.counts.withdrawn ?? 0)],
    ['En proceso', d.counts.in_process ?? 0],
    ['Admitidos', (d.counts.admitted ?? 0) + (d.counts.enrolled ?? 0)],
    ['Matriculados', d.counts.enrolled ?? 0],
  ] : []

  return (
    <div className="space-y-3">
      {d && d.counts.total > 0 && (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Embudo de admisión">
          {funnel.map(([label, n]) => (
            <Card key={label} className="gap-0 py-3"><CardContent><div className="text-muted-foreground text-xs">{label}</div><div className="text-xl font-semibold tabular-nums">{n}</div></CardContent></Card>
          ))}
        </div>
      )}
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-52 flex-1">
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar aspirante" placeholder="Buscar por nombre, documento o código" className="pl-8" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
        <Choice ariaLabel="Estado del aspirante" className="w-48" value={status} onChange={setStatus} options={STATUS_OPTIONS} />
        <Choice ariaLabel="Grado al que aspira" className="w-40" value={level} onChange={setLevel} options={[{ value: 'all', label: 'Todo grado' }, ...o.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
      </div>
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!d && !query.isError && <Skeleton className="h-72 w-full" />}
      {d && d.rows.length === 0 && <EmptyState title={d.counts.total ? 'Ningún aspirante coincide con el filtro' : 'Aún no hay aspirantes'} description={d.counts.total ? undefined : `Comparta el enlace de pre-inscripción: ${o.public_url}`} />}
      {d && d.rows.length > 0 && (
        <Card className="py-0"><CardContent className="overflow-x-auto px-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Aspirante</TableHead>
                <TableHead>Grado</TableHead>
                <TableHead>Acudiente</TableHead>
                <TableHead>Documentos</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="w-8" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {d.rows.map((a) => (
                <TableRow key={a.id} className="cursor-pointer" data-applicant={a.name}>
                  <TableCell>
                    <Link to={`/matricula/aspirantes/${a.id}`} className="font-medium hover:underline">{a.name}</Link>
                    <div className="text-muted-foreground font-mono text-xs">{a.code}</div>
                  </TableCell>
                  <TableCell>{a.level}</TableCell>
                  <TableCell>{a.guardian}</TableCell>
                  <TableCell>
                    <span className="tabular-nums">{a.documents.approved}/{a.documents.required}</span>
                    {a.documents.pending_review > 0 && <Badge variant="outline" className="ml-2">{a.documents.pending_review} por revisar</Badge>}
                    {a.documents.rejected > 0 && <Badge variant="outline" className="text-destructive ml-2">{a.documents.rejected} rechazado</Badge>}
                  </TableCell>
                  <TableCell>
                    <Badge className={APPLICANT_CLASS[a.status]}>{a.status_label}</Badge>
                    {a.status === 'in_process' && (
                      <div className="text-muted-foreground mt-0.5 text-xs">
                        {a.route.validated ? 'Validado' : a.route.interview ? 'Test listo · falta validar' : a.interview_at ? `Psicología: ${formatDateTime(a.interview_at)}` : 'Sin citas'}
                      </div>
                    )}
                    {a.status === 'admitted' && a.route.payment && (
                      <div className="text-muted-foreground mt-0.5 text-xs">{a.route.payment.complete ? 'Pago verificado' : a.route.payment.pending ? 'Pago por verificar' : 'Pago pendiente'}</div>
                    )}
                  </TableCell>
                  <TableCell><Link to={`/matricula/aspirantes/${a.id}`} aria-label={`Abrir ${a.name}`}><ChevronRight className="text-muted-foreground size-4" /></Link></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent></Card>
      )}
    </div>
  )
}
