import { Checkbox } from '@/components/ui/checkbox'
import { Label } from '@/components/ui/label'
import type { PermissionModule } from '@/types/api'

interface Props {
  modules: PermissionModule[]
  value: string[]
  onChange: (next: string[]) => void
  disabled?: boolean
  /** Permisos que el usuario actual puede otorgar (los demás se muestran bloqueados). */
  grantable?: Set<string> | null
}

export function PermissionMatrix({ modules, value, onChange, disabled, grantable }: Props) {
  const selected = new Set(value)
  const canGrant = (name: string) => !grantable || grantable.has(name) || selected.has(name)

  const toggle = (names: string[], on: boolean) => {
    const next = new Set(selected)
    names.filter(canGrant).forEach((n) => (on ? next.add(n) : next.delete(n)))
    onChange([...next].sort())
  }

  return (
    <div className="divide-y rounded-lg border">
      {modules.map((m) => {
        const names = m.permissions.map((p) => p.name)
        const count = names.filter((n) => selected.has(n)).length
        const state = count === 0 ? false : count === names.length ? true : 'indeterminate'
        return (
          <fieldset key={m.module} className="grid gap-3 p-4 md:grid-cols-[14rem_1fr]">
            <legend className="sr-only">{m.label}</legend>
            <Label className="self-start font-semibold">
              <Checkbox checked={state} disabled={disabled} onCheckedChange={(v) => toggle(names, v === true)} aria-label={`Todos los permisos de ${m.label}`} />
              {m.label}
              <span className="text-muted-foreground text-xs font-normal">
                {count}/{names.length}
              </span>
            </Label>
            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
              {m.permissions.map((p) => (
                <Label key={p.name} className="items-start text-sm font-normal" title={p.name}>
                  <Checkbox className="mt-0.5" checked={selected.has(p.name)} disabled={disabled || !canGrant(p.name)} onCheckedChange={(v) => toggle([p.name], v === true)} />
                  <span>{p.description}</span>
                </Label>
              ))}
            </div>
          </fieldset>
        )
      })}
    </div>
  )
}
