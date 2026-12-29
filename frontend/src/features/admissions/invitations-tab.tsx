import { useState } from 'react'
import { Copy, Loader2, MailCheck, MailWarning, RotateCw, Send } from 'lucide-react'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { api, useInvitations } from './api'
import { INVITATION_STATE } from './logic'
import type { InviteResult, Overview } from './types'

const STATE_CLASS = {
  sent: 'border-transparent bg-sky-100 text-sky-900 dark:bg-sky-950 dark:text-sky-100',
  used: 'border-transparent bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
  expired: 'border-transparent bg-muted text-muted-foreground',
  failed: 'border-transparent bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
} as const

/** Secretaría envía por correo el enlace personal para que la familia cargue la información del aspirante. */
export function InvitationsTab({ o }: { o: Overview }) {
  const qc = useQueryClient()
  const query = useInvitations(o.can.manage)
  const [f, setF] = useState({ guardian_name: '', email: '', level: 'none' })
  const [last, setLast] = useState<InviteResult | null>(null)
  const done = (r: InviteResult) => {
    setLast(r)
    qc.invalidateQueries({ queryKey: ['admissions'] })
    if (r.mail_sent) toast.success(`Enlace enviado a ${r.invitation.email}.`)
    else toast.warning('No fue posible enviar el correo. Copie el enlace y envíelo por otro medio.')
  }
  const invite = useMutation({ mutationFn: api.invite, onSuccess: done })
  const resend = useMutation({ mutationFn: api.resendInvitation, onSuccess: done })
  const valid = f.guardian_name.trim().length >= 3 && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.trim())
  const submit = async () => {
    try {
      await invite.mutateAsync({ guardian_name: f.guardian_name.trim(), email: f.email.trim(), academic_level_id: f.level === 'none' ? undefined : Number(f.level) })
      setF({ guardian_name: '', email: '', level: 'none' })
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  const copy = (url: string) => navigator.clipboard?.writeText(url).then(() => toast.success('Enlace copiado.'))

  return (
    <div className="space-y-4">
      {o.can.manage && (
        <Card>
          <CardHeader>
            <CardTitle className="text-base">Enviar enlace de inscripción</CardTitle>
            <CardDescription>Cuando una familia contacte al colegio para matricular a su hijo, envíele este enlace por correo: allí carga la información básica del aspirante y los documentos. Luego secretaría la valida. El enlace es personal, sirve una sola vez y vence en 30 días.</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="grid gap-3 md:grid-cols-[1fr_1fr_12rem_auto] md:items-end">
              <div className="space-y-1.5"><Label htmlFor="inv-name">Nombre del acudiente</Label><Input id="inv-name" maxLength={120} value={f.guardian_name} onChange={(e) => setF({ ...f, guardian_name: e.target.value })} /></div>
              <div className="space-y-1.5"><Label htmlFor="inv-email">Correo electrónico</Label><Input id="inv-email" type="email" maxLength={150} value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} /></div>
              <div className="space-y-1.5"><Label>Grado <span className="text-muted-foreground font-normal">(opcional)</span></Label>
                <Choice ariaLabel="Grado al que aspira" value={f.level} onChange={(v) => setF({ ...f, level: v })} options={[{ value: 'none', label: 'Lo elige la familia' }, ...o.levels.map((l) => ({ value: String(l.id), label: l.name }))]} />
              </div>
              <Button onClick={submit} disabled={!valid || invite.isPending}>{invite.isPending ? <Loader2 className="animate-spin" /> : <Send />} Enviar enlace</Button>
            </div>
            {last && (
              <div className={`flex flex-wrap items-center gap-2 rounded-lg border p-3 text-sm ${last.mail_sent ? '' : 'border-amber-300 dark:border-amber-800'}`} data-testid="invite-result">
                {last.mail_sent ? <MailCheck className="size-4 text-emerald-600" /> : <MailWarning className="size-4 text-amber-600" />}
                <span className="flex-1">{last.mail_sent ? `Correo enviado a ${last.invitation.email}.` : `El correo a ${last.invitation.email} no salió. Comparta el enlace por otro medio:`}</span>
                <Input readOnly value={last.url} aria-label="Enlace de inscripción" className="max-w-md font-mono text-xs" />
                <Button size="sm" variant="outline" onClick={() => copy(last.url)}><Copy /> Copiar</Button>
              </div>
            )}
            {o.settings.access === 'open' && <p className="text-muted-foreground text-xs">La pre-inscripción también está abierta sin invitación (Configuración).</p>}
          </CardContent>
        </Card>
      )}
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!query.data && !query.isError && <Skeleton className="h-40 w-full" />}
      {query.data && query.data.length === 0 && <EmptyState title="Aún no se han enviado enlaces" />}
      {query.data && query.data.length > 0 && (
        <Card className="py-0"><CardContent className="overflow-x-auto px-0">
          <Table>
            <TableHeader><TableRow><TableHead>Acudiente</TableHead><TableHead>Grado</TableHead><TableHead>Estado</TableHead><TableHead>Último envío</TableHead><TableHead /></TableRow></TableHeader>
            <TableBody>
              {query.data.map((i) => (
                <TableRow key={i.id} data-invitation={i.email}>
                  <TableCell><div className="font-medium">{i.guardian_name}</div><div className="text-muted-foreground text-xs">{i.email}</div></TableCell>
                  <TableCell>{i.level ?? '—'}</TableCell>
                  <TableCell>
                    <Badge className={STATE_CLASS[i.state]}>{INVITATION_STATE[i.state]}</Badge>
                    {i.applicant && <Link to={`/matricula/aspirantes/${i.applicant.id}`} className="mt-0.5 block text-xs hover:underline">{i.applicant.name} · {i.applicant.code}</Link>}
                  </TableCell>
                  <TableCell className="text-xs">{i.last_sent_at ? formatDateTime(i.last_sent_at) : '—'}{i.sent_count > 1 && ` (${i.sent_count} envíos)`}<div className="text-muted-foreground">{i.by}</div></TableCell>
                  <TableCell>
                    {o.can.manage && i.state !== 'used' && (
                      <Button size="sm" variant="ghost" disabled={resend.isPending} onClick={() => resend.mutateAsync(i.id).catch((e) => toast.error(errorText(e)))}><RotateCw /> Reenviar</Button>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </CardContent></Card>
      )}
    </div>
  )
}
