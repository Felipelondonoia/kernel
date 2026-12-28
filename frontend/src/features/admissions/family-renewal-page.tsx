import { useState } from 'react'
import { CheckCircle2, FileDown, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { formatDateTime } from '@/lib/utils'
import { downloadSheet, useAnswerRenewal, useFamilyRenewals } from './api'
import { RENEWAL_CLASS } from './logic'
import type { FamilyRenewals } from './types'

type Child = FamilyRenewals['children'][number]

/** La familia renueva la matrícula de sus hijos desde el celular y actualiza sus datos. */
export function FamilyRenewalPage() {
  const query = useFamilyRenewals()
  const d = query.data
  return (
    <div className="space-y-4">
      <PageHeader title="Renovar matrícula" description={d?.target ? `Confirme si sus hijos continúan en el colegio el ${d.target.name.toLowerCase()}.` : 'Renovación de la matrícula para el año siguiente.'} />
      {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
      {!d && !query.isError && <Skeleton className="h-64 w-full" />}
      {d && d.children.length === 0 && <EmptyState title="No hay renovaciones abiertas" description="El colegio le avisará cuando abra la renovación de matrícula." />}
      {d && d.children.map((c) => <ChildCard key={c.id} c={c} d={d} />)}
    </div>
  )
}

function ChildCard({ c, d }: { c: Child; d: FamilyRenewals }) {
  const answer = useAnswerRenewal()
  const [mode, setMode] = useState<'idle' | 'continue' | 'decline'>('idle')
  const [address, setAddress] = useState(c.data.address ?? '')
  const [eps, setEps] = useState(c.data.health_insurer ?? '')
  const [mobile, setMobile] = useState(d.guardian?.mobile ?? '')
  const [email, setEmail] = useState(d.guardian?.email ?? '')
  const [reason, setReason] = useState('')
  const send = async (cont: boolean) => {
    try {
      await answer.mutateAsync(cont
        ? { id: c.id, continue: true, address: address.trim() || undefined, health_insurer: eps.trim() || undefined, guardian_mobile: mobile.trim() || undefined, guardian_email: email.trim() || undefined }
        : { id: c.id, continue: false, reason: reason.trim() })
      setMode('idle')
      toast.success(cont ? `Listo: ${c.name} continúa. Secretaría completará la matrícula.` : 'Gracias por avisarnos.')
    } catch (e) {
      toast.error(errorText(e, 'No fue posible enviar la respuesta.'))
    }
  }
  const nextText = c.status === 'graduated' ? 'Se gradúa como bachiller este año.' : c.promotion === 'not_promoted' ? `Repite ${c.proposed_level?.toLowerCase()}.` : c.promotion === 'pending' ? `Pasaría a ${c.proposed_level?.toLowerCase()} si aprueba la nivelación.` : `Pasa a ${c.proposed_level?.toLowerCase()}.`

  return (
    <Card data-child={c.name}>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div>
            <CardTitle className="text-lg">{c.name}</CardTitle>
            <CardDescription>Hoy en {c.from_group} · {nextText}</CardDescription>
          </div>
          <Badge className={RENEWAL_CLASS[c.status]}>{c.status === 'pending' ? 'Falta su respuesta' : c.status_label}</Badge>
        </div>
      </CardHeader>
      <CardContent className="space-y-3">
        {c.status === 'confirmed' && <p className="flex items-center gap-2 text-sm"><CheckCircle2 className="size-4 text-emerald-600" /> Confirmó la renovación{c.family_confirmed_at && ` el ${formatDateTime(c.family_confirmed_at)}`}. Secretaría completará la matrícula.</p>}
        {c.status === 'declined' && <p className="text-sm">Informó que no continúa{c.decline_reason && `: ${c.decline_reason}`}. Si cambia de opinión, comuníquese con secretaría.</p>}
        {c.status === 'enrolled' && (
          <div className="flex flex-wrap items-center gap-3 text-sm">
            <span>Matriculado en el grupo <strong>{c.group}</strong> para el {d.target?.name.toLowerCase()}.</span>
            {c.enrollment_id && <Button size="sm" variant="outline" onClick={() => downloadSheet(c.enrollment_id!, c.name).catch((e) => toast.error(errorText(e)))}><FileDown /> Hoja de matrícula</Button>}
          </div>
        )}
        {c.can_answer && mode === 'idle' && (
          <div className="flex flex-col gap-2 sm:flex-row">
            <Button className="sm:flex-1" onClick={() => setMode('continue')}>Sí, continúa en el colegio</Button>
            <Button variant="outline" onClick={() => setMode('decline')}>No continúa</Button>
          </div>
        )}
        {c.can_answer && mode === 'continue' && (
          <div className="space-y-3 rounded-lg border p-3">
            <p className="text-sm font-medium">Revise y actualice los datos</p>
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-1.5"><Label htmlFor={`addr-${c.id}`}>Dirección de {c.name.split(' ')[0]}</Label><Input id={`addr-${c.id}`} value={address} onChange={(e) => setAddress(e.target.value)} /></div>
              <div className="space-y-1.5"><Label htmlFor={`eps-${c.id}`}>EPS</Label><Input id={`eps-${c.id}`} value={eps} onChange={(e) => setEps(e.target.value)} /></div>
              <div className="space-y-1.5"><Label htmlFor={`mob-${c.id}`}>Su celular</Label><Input id={`mob-${c.id}`} inputMode="tel" value={mobile} onChange={(e) => setMobile(e.target.value)} /></div>
              <div className="space-y-1.5"><Label htmlFor={`mail-${c.id}`}>Su correo de contacto</Label><Input id={`mail-${c.id}`} type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></div>
            </div>
            <div className="flex gap-2">
              <Button onClick={() => send(true)} disabled={answer.isPending}>{answer.isPending && <Loader2 className="animate-spin" />} Confirmar la renovación</Button>
              <Button variant="ghost" onClick={() => setMode('idle')}>Cancelar</Button>
            </div>
          </div>
        )}
        {c.can_answer && mode === 'decline' && (
          <div className="space-y-2 rounded-lg border p-3">
            <Label htmlFor={`reason-${c.id}`}>¿Por qué no continúa?</Label>
            <Input id={`reason-${c.id}`} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Ej.: nos trasladamos de ciudad" />
            <div className="flex gap-2">
              <Button variant="destructive" onClick={() => send(false)} disabled={reason.trim().length < 3 || answer.isPending}>Enviar</Button>
              <Button variant="ghost" onClick={() => setMode('idle')}>Cancelar</Button>
            </div>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
