import { useState } from 'react'
import { Link } from 'react-router'
import { Lock } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { useReferralInbox, useRespondReferral } from './api'
import { formatDate, TYPE_SHORT } from './labels'
import type { Referral } from './types'
import { Choice } from '@/components/common/choice'
import { errorText } from '@/lib/api-errors'

/** Bandeja de orientación escolar: remisiones internas de los casos de convivencia. */
export function ReferralsPage() {
  const [onlyOpen, setOnlyOpen] = useState(true)
  const query = useReferralInbox(onlyOpen)

  return (
    <div className="space-y-6">
      <PageHeader title="Remisiones a orientación" description="Estudiantes remitidos desde los casos de convivencia. Su respuesta es reservada: coordinación solo ve que fue atendida." />
      <div role="tablist" aria-label="Filtro" className="bg-muted inline-flex gap-1 rounded-lg p-1">
        {[[true, 'Pendientes'], [false, 'Todas']].map(([v, label]) => (
          <button key={String(v)} role="tab" aria-selected={onlyOpen === v} onClick={() => setOnlyOpen(v as boolean)}
            className={cn('rounded-md px-3 py-1.5 text-sm', onlyOpen === v ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label as string}</button>
        ))}
      </div>
      {query.isError ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : !query.data ? (
        <Skeleton className="h-40" />
      ) : query.data.length === 0 ? (
        <Card><EmptyState title={onlyOpen ? 'No hay remisiones pendientes' : 'No hay remisiones'} /></Card>
      ) : (
        <div className="grid gap-4 md:grid-cols-2">
          {query.data.map((r) => <ReferralCard key={r.id} r={r} />)}
        </div>
      )}
    </div>
  )
}

function ReferralCard({ r }: { r: Referral }) {
  const respond = useRespondReferral()
  const [status, setStatus] = useState<Referral['status']>(r.status === 'sent' ? 'received' : r.status)
  const [response, setResponse] = useState(r.response ?? '')
  const [error, setError] = useState<string>()

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setError(undefined)
    try {
      const res = await respond.mutateAsync({ id: r.id, status, response: response.trim() || null })
      toast.success(res.message)
    } catch (err) {
      setError(errorText(err))
    }
  }

  return (
    <Card>
      <CardContent className="space-y-3">
        <div className="flex items-start justify-between gap-2">
          <div>
            <Link to={`/estudiantes/${r.student.id}`} className="font-medium hover:underline">{r.student.name}</Link>
            <div className="text-muted-foreground text-xs">
              {r.case && <Link to={`/convivencia/${r.case.id}`} className="hover:underline">{r.case.code}</Link>} · {r.case && TYPE_SHORT[r.case.situation_type]} · remitido por {r.sent_by} el {formatDate(r.created_at)}
            </div>
          </div>
          <Badge variant={r.status === 'sent' ? 'default' : 'outline'}>{r.status_label}</Badge>
        </div>
        <p className="text-sm">{r.reason}</p>
        {r.can_respond ? (
          <form onSubmit={save} className="grid gap-3" noValidate>
            <FormField id={`ref-${r.id}-status`} label="Estado">
              <Choice id={`ref-${r.id}-status`} value={status} onChange={(v) => setStatus(v as Referral['status'])}
                options={[{ value: 'received', label: 'Recibida' }, { value: 'attended', label: 'Atendida' }, { value: 'closed', label: 'Cerrada' }]} />
            </FormField>
            <FormField id={`ref-${r.id}-response`} label="Respuesta (reservada)" error={error}>
              <Textarea id={`ref-${r.id}-response`} rows={3} maxLength={5000} value={response} onChange={(e) => setResponse(e.target.value)} />
            </FormField>
            <div className="flex items-center justify-between">
              <span className="text-muted-foreground flex items-center gap-1 text-xs"><Lock className="size-3" /> Solo la ve orientación escolar.</span>
              <Button type="submit" size="sm" disabled={respond.isPending}>Guardar</Button>
            </div>
          </form>
        ) : (
          r.response && <p className="text-muted-foreground text-sm whitespace-pre-line">{r.response}</p>
        )}
      </CardContent>
    </Card>
  )
}
