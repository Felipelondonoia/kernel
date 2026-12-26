import { Checkbox } from '@/components/ui/checkbox'
import { cn } from '@/lib/utils'
import type { Scope } from './audience'
import type { Audience, CommunicationOptions } from './types'

/** Elige a quién va dirigido: tipos de destinatario y alcance (toda la institución, grados o grupos). */
export function AudiencePicker({ options, value, onChange, scope, onScope, error }: {
  options: CommunicationOptions
  value: Audience
  onChange: (a: Audience) => void
  scope: Scope
  onScope: (s: Scope) => void
  error?: string
}) {
  const full = options.permissions.publish_all
  const toggle = (list: number[] | undefined, id: number) => (list?.includes(id) ? list.filter((x) => x !== id) : [...(list ?? []), id])
  const chip = (on: boolean) => cn('rounded-full border px-3 py-1 text-sm', on ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted')
  const effective: Scope = full ? scope : 'groups'
  const filterable = value.targets.some((t) => t !== 'staff')

  return (
    <fieldset className="grid gap-3">
      <legend className="mb-1 text-sm font-medium">Destinatarios</legend>
      <div className="flex flex-wrap gap-x-5 gap-y-2">
        {options.targets.map((t) => (
          <label key={t.value} className="flex items-center gap-2 text-sm">
            <Checkbox checked={value.targets.includes(t.value)}
              onCheckedChange={(v) => onChange({ ...value, targets: v === true ? [...value.targets, t.value] : value.targets.filter((x) => x !== t.value) })} />
            {t.label}
          </label>
        ))}
      </div>
      {full && filterable && (
        <div role="radiogroup" aria-label="Alcance" className="bg-muted inline-flex w-fit gap-1 rounded-lg p-1">
          {([['all', 'Toda la institución'], ['levels', 'Por grados'], ['groups', 'Por grupos']] as [Scope, string][]).map(([s, label]) => (
            <button key={s} type="button" role="radio" aria-checked={scope === s} onClick={() => onScope(s)}
              className={cn('rounded-md px-3 py-1 text-sm', scope === s ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground')}>{label}</button>
          ))}
        </div>
      )}
      {filterable && effective === 'levels' && (
        <div className="flex flex-wrap gap-2" aria-label="Grados">
          {options.levels.map((l) => (
            <button key={l.id} type="button" aria-pressed={!!value.level_ids?.includes(l.id)} className={chip(!!value.level_ids?.includes(l.id))}
              onClick={() => onChange({ ...value, level_ids: toggle(value.level_ids, l.id) })}>{l.name}</button>
          ))}
        </div>
      )}
      {filterable && effective === 'groups' && (
        <div className="grid gap-1.5">
          {!full && <p className="text-muted-foreground text-xs">Puede escribir a las familias y estudiantes de los grupos donde dicta clase o es director.</p>}
          <div className="flex flex-wrap gap-2" aria-label="Grupos">
            {options.groups.map((g) => (
              <button key={g.id} type="button" aria-pressed={!!value.group_ids?.includes(g.id)} className={chip(!!value.group_ids?.includes(g.id))}
                onClick={() => onChange({ ...value, group_ids: toggle(value.group_ids, g.id) })}>{g.code}</button>
            ))}
          </div>
        </div>
      )}
      {error && <p role="alert" className="text-destructive text-xs">{error}</p>}
    </fieldset>
  )
}
