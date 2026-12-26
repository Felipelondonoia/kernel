import { useState } from 'react'
import { Link } from 'react-router'
import { Ban, Download, Search } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { downloadPdf, useDocuments } from './api'
import { RevokeDialog } from './revoke-dialog'
import type { DocumentOptions, IssuedDocument } from './types'

/** Registro de documentos emitidos, con anulación. */
export function RegistryTab({ options }: { options: DocumentOptions }) {
  const [type, setType] = useState('all')
  const [status, setStatus] = useState('all')
  const [term, setTerm] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [revoking, setRevoking] = useState<IssuedDocument | null>(null)
  const query = useDocuments({ page, type: type === 'all' ? undefined : type, status: status === 'all' ? undefined : status, search: search || undefined })

  return (
    <div className="space-y-4">
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
        <Choice ariaLabel="Tipo" className="lg:w-56" value={type} onChange={(v) => { setType(v); setPage(1) }}
          options={[{ value: 'all', label: 'Todos los tipos' }, ...options.types]} />
        <Choice ariaLabel="Estado" className="lg:w-40" value={status} onChange={(v) => { setStatus(v); setPage(1) }}
          options={[{ value: 'all', label: 'Todos' }, { value: 'valid', label: 'Vigentes' }, { value: 'revoked', label: 'Anulados' }]} />
        <form className="relative lg:ml-auto lg:w-80" onSubmit={(e) => { e.preventDefault(); setSearch(term.trim()); setPage(1) }}>
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar documentos" placeholder="Número, código, estudiante o documento" className="pl-8" value={term} onChange={(e) => setTerm(e.target.value)} />
        </form>
      </div>
      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : query.data && query.data.data.length === 0 ? (
          <EmptyState title="No hay documentos con estos filtros" />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Número</TableHead>
                <TableHead>Documento</TableHead>
                <TableHead>Estudiante</TableHead>
                <TableHead>Emitido</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="text-right">Acciones</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!query.data ? <TableSkeletonRows columns={6} /> : query.data.data.map((d) => (
                <TableRow key={d.id}>
                  <TableCell>
                    <div className="font-medium">{d.number}</div>
                    <div className="text-muted-foreground font-mono text-xs">{d.verification_code}</div>
                  </TableCell>
                  <TableCell className="text-sm whitespace-normal">{d.title}</TableCell>
                  <TableCell className="text-sm"><Link to={`/estudiantes/${d.student.id}`} className="hover:underline">{d.student.name}</Link></TableCell>
                  <TableCell className="text-sm">{formatDateTime(d.issued_at)}<div className="text-muted-foreground text-xs">{d.issued_by}</div></TableCell>
                  <TableCell>
                    {d.status === 'valid' ? <Badge variant="secondary">Vigente</Badge> : <Badge variant="destructive" title={d.revoke_reason ?? undefined}>Anulado</Badge>}
                    {d.revoke_reason && <div className="text-muted-foreground mt-1 max-w-48 text-xs whitespace-normal">{d.revoke_reason}</div>}
                  </TableCell>
                  <TableCell className="text-right">
                    <div className="flex justify-end gap-1">
                      <Button size="sm" variant="ghost" aria-label={`Descargar ${d.number}`}
                        onClick={() => downloadPdf(`/documents/${d.id}/pdf`, `${d.number}.pdf`).catch((err) => toast.error(errorText(err)))}><Download /></Button>
                      {d.can_revoke && <Button size="sm" variant="ghost" aria-label={`Anular ${d.number}`} onClick={() => setRevoking(d)}><Ban /></Button>}
                    </div>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>
      {revoking && <RevokeDialog doc={revoking} onClose={() => setRevoking(null)} />}
    </div>
  )
}
