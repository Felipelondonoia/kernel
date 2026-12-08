import { useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { z } from 'zod'
import { useAuth } from '@/features/auth/use-auth'
import { ApiError } from '@/lib/api'
import { FormField } from '@/components/common/form-field'
import { PageHeader } from '@/components/common/page-header'
import { ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { PermissionModule, Role } from '@/types/api'
import { usePermissionCatalog, useRole, useSaveRole } from './api'
import { PermissionMatrix } from './permission-matrix'

const schema = z.object({
  display_name: z.string().trim().min(3, 'Ingrese un nombre de al menos 3 caracteres.').max(100),
  description: z.string().max(255),
})

export function RoleEditorPage() {
  const { id } = useParams()
  const roleId = id && id !== 'nuevo' ? Number(id) : undefined
  const role = useRole(roleId)
  const catalog = usePermissionCatalog()

  if (role.isError) return <ErrorState error={role.error} onRetry={() => role.refetch()} />
  if (catalog.isError) return <ErrorState error={catalog.error} onRetry={() => catalog.refetch()} />
  if ((roleId && !role.data) || !catalog.data) return <Skeleton className="h-96 rounded-xl" />

  return <RoleForm key={roleId ?? 'nuevo'} role={role.data} modules={catalog.data} />
}

function RoleForm({ role, modules }: { role?: Role; modules: PermissionModule[] }) {
  const roleId = role?.id
  const navigate = useNavigate()
  const { user, can } = useAuth()
  const save = useSaveRole()

  const [displayName, setDisplayName] = useState(role?.display_name ?? '')
  const [description, setDescription] = useState(role?.description ?? '')
  const [permissions, setPermissions] = useState<string[]>(role?.permissions ?? [])
  const [errors, setErrors] = useState<Record<string, string>>({})

  const isSuper = user?.roles.some((r) => r.name === 'superadministrador') ?? false
  const holdsRole = !!role && !!user?.roles.some((r) => r.name === role.name)
  const readOnly =
    (roleId ? !can('roles.update') : !can('roles.create')) ||
    role?.name === 'superadministrador' ||
    (!!role?.is_system && !isSuper) ||
    (holdsRole && !isSuper)
  const grantable = useMemo(() => (isSuper ? null : new Set(user?.permissions ?? [])), [isSuper, user])

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    const parsed = schema.safeParse({ display_name: displayName, description })
    if (!parsed.success) {
      setErrors(Object.fromEntries(parsed.error.issues.map((i) => [String(i.path[0]), i.message])))
      return
    }
    setErrors({})
    try {
      const saved = await save.mutateAsync({ id: roleId, payload: { display_name: parsed.data.display_name, description: parsed.data.description || null, permissions } })
      toast.success(roleId ? 'Rol actualizado' : 'Rol creado')
      if (!roleId) navigate(`/roles/${saved.id}`, { replace: true })
    } catch (err) {
      if (err instanceof ApiError && err.status === 422 && Object.keys(err.errors).length) {
        setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k.split('.')[0], v[0]])))
      } else {
        toast.error(err instanceof Error ? err.message : 'No fue posible guardar el rol.')
      }
    }
  }

  return (
    <form onSubmit={submit} className="space-y-6" noValidate>
      <PageHeader
        title={role ? role.display_name : 'Nuevo rol'}
        description={readOnly ? 'Vista de solo lectura: su perfil no puede modificar este rol.' : `${permissions.length} permisos seleccionados`}
        actions={
          <>
            {role?.is_system && <Badge variant="secondary">Rol de sistema</Badge>}
            <Button type="button" variant="outline" onClick={() => navigate('/roles')}>
              Volver
            </Button>
            {!readOnly && (
              <Button type="submit" disabled={save.isPending}>
                {save.isPending && <Loader2 className="animate-spin" />}
                Guardar
              </Button>
            )}
          </>
        }
      />
      <Card>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <FormField id="display_name" label="Nombre del rol" error={errors.display_name}>
            <Input id="display_name" value={displayName} disabled={readOnly} aria-invalid={!!errors.display_name} onChange={(e) => setDisplayName(e.target.value)} />
          </FormField>
          <FormField id="description" label="Descripción" error={errors.description}>
            <Textarea id="description" value={description} disabled={readOnly} rows={1} onChange={(e) => setDescription(e.target.value)} />
          </FormField>
        </CardContent>
      </Card>
      {errors.permissions && <p className="text-destructive text-sm">{errors.permissions}</p>}
      <PermissionMatrix modules={modules} value={permissions} onChange={setPermissions} disabled={readOnly} grantable={grantable} />
    </form>
  )
}
