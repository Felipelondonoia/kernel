import { useState } from 'react'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import type { User } from '@/types/api'
import { useRoleOptions, useSyncUserRoles } from './api'

export function UserRolesDialog({ user, onOpenChange }: { user: User | null; onOpenChange: (open: boolean) => void }) {
  return (
    <Dialog open={!!user} onOpenChange={onOpenChange}>
      <DialogContent>{user && <RolesForm key={user.id} user={user} onDone={() => onOpenChange(false)} />}</DialogContent>
    </Dialog>
  )
}

function RolesForm({ user, onDone }: { user: User; onDone: () => void }) {
  const roles = useRoleOptions()
  const sync = useSyncUserRoles()
  const [selected, setSelected] = useState<string[]>(() => user.roles?.map((r) => r.name) ?? [])
  const [error, setError] = useState<string | null>(null)

  const submit = async () => {
    setError(null)
    try {
      await sync.mutateAsync({ id: user.id, roles: selected })
      toast.success('Roles actualizados')
      onDone()
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No fue posible actualizar los roles.')
    }
  }

  return (
    <>
        <DialogHeader>
          <DialogTitle>Roles de {user.name}</DialogTitle>
          <DialogDescription>Solo puede asignar roles cuyos permisos usted posee. El cambio queda registrado en la auditoría.</DialogDescription>
        </DialogHeader>
        {roles.isLoading ? (
          <p className="text-muted-foreground text-sm">Cargando roles…</p>
        ) : (
          <div className="grid gap-3">
            {roles.data?.map((role) => (
              <Label key={role.name} className="items-start font-normal">
                <Checkbox
                  className="mt-0.5"
                  checked={selected.includes(role.name)}
                  onCheckedChange={(v) => setSelected((s) => (v ? [...s, role.name] : s.filter((r) => r !== role.name)))}
                />
                <span className="grid gap-0.5">
                  <span className="flex items-center gap-2">
                    {role.display_name}
                    {role.is_system && <Badge variant="secondary">Sistema</Badge>}
                  </span>
                  {role.description && <span className="text-muted-foreground text-xs">{role.description}</span>}
                </span>
              </Label>
            ))}
          </div>
        )}
        {error && (
          <div role="alert" className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm">
            {error}
          </div>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onDone}>
            Cancelar
          </Button>
          <Button onClick={submit} disabled={sync.isPending}>
            {sync.isPending && <Loader2 className="animate-spin" />}
            Guardar roles
          </Button>
        </DialogFooter>
    </>
  )
}
