import { Fragment, useState } from 'react'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ChevronDown, ChevronRight } from 'lucide-react'
import { useDebounce } from '@/hooks/use-debounce'
import { http, toParams } from '@/lib/api'
import { formatDateTime } from '@/lib/utils'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { AuditLog, Paginated } from '@/types/api'

const EVENT_LABELS: Record<string, string> = {
  'auth.login': 'Inicio de sesión',
  'auth.logout': 'Cierre de sesión',
  'user.created': 'Usuario creado',
  'user.updated': 'Usuario editado',
  'user.activated': 'Usuario activado',
  'user.deactivated': 'Usuario desactivado',
  'user.roles_updated': 'Roles de usuario',
  'user.permissions_updated': 'Permisos de usuario',
  'role.created': 'Rol creado',
  'role.updated': 'Rol editado',
  'role.activated': 'Rol activado',
  'role.deactivated': 'Rol desactivado',
}

export function AuditPage() {
  const [page, setPage] = useState(1)
  const [event, setEvent] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [expanded, setExpanded] = useState<number | null>(null)
  const debouncedEvent = useDebounce(event)

  const params = { page, filter: { event: debouncedEvent, from, to } }
  const query = useQuery({
    queryKey: ['audit-logs', params],
    queryFn: async () => (await http.get<Paginated<AuditLog>>('/audit-logs', { params: toParams(params) })).data,
    placeholderData: keepPreviousData,
  })

  return (
    <div className="space-y-6">
      <PageHeader title="Auditoría" description="Bitácora inmutable de operaciones críticas: accesos, usuarios, roles y permisos." />
      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-3 border-b p-4 md:flex-row md:items-end">
          <div className="grid gap-1 md:w-64">
            <Label htmlFor="event" className="text-xs">Evento (prefijo)</Label>
            <Input id="event" placeholder="p. ej. user. o auth.login" value={event} onChange={(e) => { setEvent(e.target.value); setPage(1) }} />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="audit-from" className="text-xs">Desde</Label>
            <Input id="audit-from" type="date" value={from} max={to || undefined} onChange={(e) => { setFrom(e.target.value); setPage(1) }} />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="audit-to" className="text-xs">Hasta</Label>
            <Input id="audit-to" type="date" value={to} min={from || undefined} onChange={(e) => { setTo(e.target.value); setPage(1) }} />
          </div>
          {(event || from || to) && (
            <Button variant="ghost" onClick={() => { setEvent(''); setFrom(''); setTo(''); setPage(1) }}>
              Limpiar
            </Button>
          )}
        </div>
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="w-8" />
                <TableHead>Fecha</TableHead>
                <TableHead>Evento</TableHead>
                <TableHead>Usuario</TableHead>
                <TableHead className="hidden md:table-cell">Registro</TableHead>
                <TableHead className="hidden lg:table-cell">IP</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={6} />
              ) : !query.data?.data.length ? (
                <TableRow>
                  <TableCell colSpan={6}>
                    <EmptyState title="Sin registros para los filtros seleccionados" />
                  </TableCell>
                </TableRow>
              ) : (
                query.data.data.map((log) => (
                  <Fragment key={log.id}>
                    <TableRow>
                      <TableCell>
                        <Button variant="ghost" size="icon" className="size-7" aria-expanded={expanded === log.id} aria-label="Ver detalle" onClick={() => setExpanded((x) => (x === log.id ? null : log.id))}>
                          {expanded === log.id ? <ChevronDown /> : <ChevronRight />}
                        </Button>
                      </TableCell>
                      <TableCell className="text-muted-foreground">{formatDateTime(log.created_at)}</TableCell>
                      <TableCell>
                        <Badge variant="outline">{EVENT_LABELS[log.event] ?? log.event}</Badge>
                      </TableCell>
                      <TableCell>{log.user?.name ?? 'Sistema'}</TableCell>
                      <TableCell className="text-muted-foreground hidden md:table-cell">
                        {log.auditable_type ? `${log.auditable_type.split('\\').pop()} #${log.auditable_id}` : '—'}
                      </TableCell>
                      <TableCell className="text-muted-foreground hidden font-mono text-xs lg:table-cell">{log.ip_address ?? '—'}</TableCell>
                    </TableRow>
                    {expanded === log.id && (
                      <TableRow className="bg-muted/30 hover:bg-muted/30">
                        <TableCell colSpan={6}>
                          <div className="grid gap-3 md:grid-cols-2">
                            {(['old_values', 'new_values'] as const).map((k) => (
                              <div key={k}>
                                <p className="text-muted-foreground mb-1 text-xs font-medium uppercase">{k === 'old_values' ? 'Antes' : 'Después'}</p>
                                <pre className="bg-background overflow-x-auto rounded-md border p-3 text-xs whitespace-pre-wrap">{log[k] ? JSON.stringify(log[k], null, 2) : '—'}</pre>
                              </div>
                            ))}
                          </div>
                        </TableCell>
                      </TableRow>
                    )}
                  </Fragment>
                ))
              )}
            </TableBody>
          </Table>
        )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
    </div>
  )
}
