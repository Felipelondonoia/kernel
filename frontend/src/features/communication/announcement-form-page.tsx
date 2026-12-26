import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { useCommunicationOptions, usePublishAnnouncement } from './api'
import { audienceFor } from './audience'
import { AudiencePicker } from './audience-picker'
import type { Audience } from './types'

export function AnnouncementFormPage() {
  const options = useCommunicationOptions()
  const publish = usePublishAnnouncement()
  const navigate = useNavigate()
  const [title, setTitle] = useState('')
  const [body, setBody] = useState('')
  const [ack, setAck] = useState(false)
  const [audience, setAudience] = useState<Audience>({ targets: ['guardians'], level_ids: [], group_ids: [] })
  const [scope, setScope] = useState<'all' | 'levels' | 'groups'>('all')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [general, setGeneral] = useState<string>()

  if (options.isError) return <ErrorState error={options.error} onRetry={() => options.refetch()} />
  const o = options.data
  if (!o) return <Skeleton className="h-96" />

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    setGeneral(undefined)
    try {
      const r = await publish.mutateAsync({ title, body, requires_ack: ack, audience: audienceFor(audience, scope, o!.permissions.publish_all) })
      toast.success(r.message)
      navigate(`/circulares/${r.data.id}`)
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      if (!Object.keys(f).length) setGeneral(errorText(err))
    }
  }
  const audienceError = Object.entries(errors).find(([k]) => k.startsWith('audience'))?.[1]

  return (
    <div className="space-y-6">
      <PageHeader title="Nueva circular" description="Llega a la bandeja de cada destinatario con un aviso. Puede pedir que confirmen la lectura." />
      <Card>
        <CardContent>
          <form onSubmit={submit} className="grid max-w-3xl gap-5" noValidate>
            <AudiencePicker options={o} value={audience} onChange={setAudience} scope={scope} onScope={setScope} error={audienceError} />
            <FormField id="title" label="Título" error={errors.title}>
              <Input id="title" maxLength={200} value={title} onChange={(e) => setTitle(e.target.value)} />
            </FormField>
            <FormField id="body" label="Contenido" error={errors.body}>
              <Textarea id="body" rows={10} maxLength={10000} value={body} onChange={(e) => setBody(e.target.value)} />
            </FormField>
            <label className="flex items-start gap-3 text-sm">
              <Switch checked={ack} onCheckedChange={setAck} aria-label="Pedir confirmación de lectura" />
              <span>
                <span className="font-medium">Pedir confirmación de lectura</span>
                <span className="text-muted-foreground block text-xs">Cada destinatario debe tocar «Confirmo que la leí». Útil para autorizaciones y citaciones generales.</span>
              </span>
            </label>
            {general && <p role="alert" className="text-destructive text-sm">{general}</p>}
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => navigate('/circulares')}>Cancelar</Button>
              <Button type="submit" disabled={publish.isPending}>{publish.isPending && <Loader2 className="animate-spin" />} Publicar</Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
