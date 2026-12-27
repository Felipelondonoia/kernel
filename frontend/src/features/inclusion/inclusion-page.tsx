import { useState } from 'react'
import { Link } from 'react-router'
import { ChevronRight, Search } from 'lucide-react'
import { Choice } from '@/components/common/choice'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { usePiars } from './api'
import { STATUS_CLASS } from './logic'

const STATUS_OPTIONS = [
  { value: 'all', label: 'Todos los estados' },
  { value: 'in_review', label: 'En revisión' },
  { value: 'approved', label: 'Aprobados' },
  { value: 'returned', label: 'Devueltos' },
]

/** Inclusión: lista de PIAR. El docente solo escribe el diagnóstico; la plataforma genera los formatos del Decreto 1421. */
export function InclusionPage() {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('all')
  const query = usePiars({ search: search.trim() || undefined, status: status === 'all' ? undefined : status })
  const d = query.data
  const family = d?.mode === 'family'

  return (
    <div className="space-y-5">
      <PageHeader
        title="Inclusión (PIAR)"
        description={family ? 'Plan Individual de Ajustes Razonables de sus hijos.' : 'Escriba el diagnóstico del estudiante: la plataforma genera los anexos del PIAR (Decreto 1421 de 2017) y aplica los ajustes.'}
      />
      {d && !family && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
          {[
            ['PIAR', d.counts.total],
            ['En revisión', d.counts.in_review],
            ['Aprobados', d.counts.approved],
            ['Devueltos', d.counts.returned],
            ['Sin confirmar por la familia', d.counts.pending_family],
          ].map(([label, n]) => (
            <Card key={label} className="gap-1 py-4">
              <CardContent className="px-4">
                <div className="text-2xl font-semibold tabular-nums">{n}</div>
                <div className="text-muted-foreground text-xs">{label}</div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}
      {!family && (
        <div className="flex flex-col gap-2 sm:flex-row">
          <div className="relative flex-1">
            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
            <Input
              className="pl-8"
              placeholder={d?.mode === 'all' ? 'Buscar estudiante para crear o abrir su PIAR' : 'Buscar en sus estudiantes'}
              aria-label="Buscar estudiante"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          <Choice id="piar-status" value={status} onChange={setStatus} options={STATUS_OPTIONS} ariaLabel="Estado" className="sm:w-52" />
        </div>
      )}
      {query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : !d ? (
        <Skeleton className="h-64 w-full" />
      ) : d.rows.length === 0 ? (
        <EmptyState title={search ? 'Sin resultados' : family ? 'Sus hijos no tienen PIAR' : 'Aún no hay PIAR'} description={search ? 'Pruebe con otro nombre, código o grupo.' : family ? 'Si su hijo tiene un diagnóstico, compártalo con el director de grupo u orientación.' : 'Busque al estudiante por su nombre para generar su PIAR.'} />
      ) : (
        <Card className="py-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Estudiante</TableHead>
                <TableHead className="hidden sm:table-cell">Grupo</TableHead>
                <TableHead>Categoría</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="w-8" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {d.rows.map((r) => (
                <TableRow key={r.student_id} className="relative">
                  <TableCell>
                    <Link to={`/inclusion/${r.student_id}`} className="font-medium after:absolute after:inset-0 hover:underline">{r.name}</Link>
                    <div className="text-muted-foreground text-xs sm:hidden">{r.group}</div>
                  </TableCell>
                  <TableCell className="hidden sm:table-cell">{r.group}</TableCell>
                  <TableCell className="max-w-72 text-sm whitespace-normal">{r.piar ? r.piar.categories.join(' · ') : <span className="text-muted-foreground">Sin PIAR</span>}</TableCell>
                  <TableCell>
                    {r.piar ? (
                      <div className="flex flex-wrap gap-1">
                        <Badge className={STATUS_CLASS[r.piar.status]}>{r.piar.status_label}</Badge>
                        {r.piar.status === 'approved' && !r.piar.family_ack_at && <Badge variant="outline">Falta la familia</Badge>}
                      </div>
                    ) : (
                      d.can_create && <span className="text-primary text-sm">Generar</span>
                    )}
                  </TableCell>
                  <TableCell><ChevronRight className="text-muted-foreground size-4" /></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Card>
      )}
    </div>
  )
}
