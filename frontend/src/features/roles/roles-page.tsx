import { Link } from 'react-router'
import { Lock, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { Can } from '@/components/common/can'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useRoles, useRoleStatus } from './api'

export function RolesPage() {
  const { can } = useAuth()
  const query = useRoles()
  const status = useRoleStatus()

  return (
    <div className="space-y-6">
      <PageHeader
        title="Roles y permisos"
        description="Los roles de sistema no se eliminan. Cada cambio de permisos queda en la auditoría."
        actions={
          <Can permission="roles.create">
            <Button asChild>
              <Link to="/roles/nuevo">
                <Plus /> Nuevo rol
              </Link>
            </Button>
          </Can>
        }
      />
      <Card className="gap-0 py-0">
        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Rol</TableHead>
                <TableHead>Usuarios</TableHead>
                <TableHead className="hidden sm:table-cell">Permisos</TableHead>
                <TableHead>Activo</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={4} />
              ) : !query.data?.length ? (
                <TableRow>
                  <TableCell colSpan={4}>
                    <EmptyState title="No hay roles" />
                  </TableCell>
                </TableRow>
              ) : (
                query.data.map((role) => (
                  <TableRow key={role.id}>
                    <TableCell>
                      <Link to={`/roles/${role.id}`} className="font-medium hover:underline">
                        {role.display_name}
                      </Link>
                      <div className="mt-0.5 flex items-center gap-2">
                        <code className="text-muted-foreground text-xs">{role.name}</code>
                        {role.is_system && (
                          <Badge variant="secondary">
                            <Lock /> Sistema
                          </Badge>
                        )}
                      </div>
                    </TableCell>
                    <TableCell className="tabular-nums">{role.users_count ?? 0}</TableCell>
                    <TableCell className="hidden tabular-nums sm:table-cell">{role.permissions?.length ?? 0}</TableCell>
                    <TableCell>
                      <Switch
                        checked={role.is_active}
                        disabled={role.is_system || !can('roles.delete') || status.isPending}
                        aria-label={`${role.is_active ? 'Desactivar' : 'Activar'} ${role.display_name}`}
                        onCheckedChange={async (checked) => {
                          try {
                            await status.mutateAsync({ id: role.id, is_active: checked })
                            toast.success(checked ? 'Rol activado' : 'Rol desactivado')
                          } catch (e) {
                            toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.')
                          }
                        }}
                      />
                    </TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        )}
      </Card>
    </div>
  )
}
