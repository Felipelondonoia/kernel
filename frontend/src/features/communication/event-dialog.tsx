import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { FormField } from '@/components/common/form-field'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { errorText, fieldErrors } from '@/lib/api-errors'
import { useSaveEvent } from './api'
import { audienceFor, scopeOf } from './audience'
import { AudiencePicker } from './audience-picker'
import type { Audience, CommunicationOptions, SchoolEvent } from './types'

export function EventDialog({ options, event, defaultDate, onClose }: { options: CommunicationOptions; event?: SchoolEvent; defaultDate: string; onClose: () => void }) {
  const save = useSaveEvent(event?.id)
  const [title, setTitle] = useState(event?.title ?? '')
  const [type, setType] = useState(event?.type ?? 'reunion_familias')
  const [allDay, setAllDay] = useState(event?.all_day ?? false)
  const [date, setDate] = useState(event?.starts_at.slice(0, 10) ?? defaultDate)
  const [start, setStart] = useState(event && !event.all_day ? event.starts_at.slice(11, 16) : '07:00')
  const [endDate, setEndDate] = useState(event?.ends_at?.slice(0, 10) ?? '')
  const [end, setEnd] = useState(event?.ends_at && !event.all_day ? event.ends_at.slice(11, 16) : '')
  const [location, setLocation] = useState(event?.location ?? '')
  const [description, setDescription] = useState(event?.description ?? '')
  const initial: Audience = event?.audience_raw ?? { targets: ['guardians'], level_ids: [], group_ids: [] }
  const [audience, setAudience] = useState<Audience>(initial)
  const [scope, setScope] = useState(scopeOf(initial))
  const [errors, setErrors] = useState<Record<string, string>>({})

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setErrors({})
    const endDay = endDate || date
    try {
      const r = await save.mutateAsync({
        title, type, all_day: allDay, location: location.trim() || null, description: description.trim() || null,
        starts_at: allDay ? date : `${date} ${start}`,
        ends_at: allDay ? (endDate || null) : end ? `${endDay} ${end}` : null,
        audience: audienceFor(audience, scope, options.permissions.publish_all),
      })
      toast.success(r.message)
      onClose()
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(Object.keys(f).length ? f : { general: errorText(err) })
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-xl">
        <form onSubmit={submit} className="grid gap-4" noValidate>
          <DialogHeader>
            <DialogTitle>{event ? 'Editar evento' : 'Nuevo evento'}</DialogTitle>
            <DialogDescription>Aparece en la agenda y en el resumen semanal de quienes lo reciben.</DialogDescription>
          </DialogHeader>
          <FormField id="ev-title" label="Título" error={errors.title}>
            <Input id="ev-title" maxLength={150} value={title} onChange={(e) => setTitle(e.target.value)} />
          </FormField>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="ev-type" label="Tipo" error={errors.type}>
              <Choice id="ev-type" value={type} onChange={setType} options={options.event_types} />
            </FormField>
            <label className="flex items-center gap-3 self-end pb-2 text-sm">
              <Switch checked={allDay} onCheckedChange={setAllDay} aria-label="Todo el día" /> Todo el día
            </label>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="ev-date" label={allDay ? 'Desde' : 'Fecha'} error={errors.starts_at}>
              <Input id="ev-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
            </FormField>
            {allDay ? (
              <FormField id="ev-end-date" label="Hasta (opcional)" error={errors.ends_at}>
                <Input id="ev-end-date" type="date" value={endDate} min={date} onChange={(e) => setEndDate(e.target.value)} />
              </FormField>
            ) : (
              <div className="grid grid-cols-2 gap-2">
                <FormField id="ev-start" label="Inicio"><Input id="ev-start" type="time" value={start} onChange={(e) => setStart(e.target.value)} /></FormField>
                <FormField id="ev-end" label="Fin" error={errors.ends_at}><Input id="ev-end" type="time" value={end} onChange={(e) => setEnd(e.target.value)} /></FormField>
              </div>
            )}
          </div>
          <FormField id="ev-location" label="Lugar (opcional)" error={errors.location}>
            <Input id="ev-location" maxLength={150} value={location} onChange={(e) => setLocation(e.target.value)} />
          </FormField>
          <FormField id="ev-desc" label="Descripción (opcional)">
            <Textarea id="ev-desc" rows={3} maxLength={2000} value={description} onChange={(e) => setDescription(e.target.value)} />
          </FormField>
          <AudiencePicker options={options} value={audience} onChange={setAudience} scope={scope} onScope={setScope}
            error={Object.entries(errors).find(([k]) => k.startsWith('audience'))?.[1]} />
          {errors.general && <p role="alert" className="text-destructive text-sm">{errors.general}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>Cancelar</Button>
            <Button type="submit" disabled={save.isPending}>{save.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
