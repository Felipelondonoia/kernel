import { useState } from 'react'
import { ArrowDown, ArrowUp, MoreHorizontal, Pencil, Plus, Power, ShieldCheck } from 'lucide-react'
import { toast } from 'sonner'
import { useAuth } from '@/features/auth/use-auth'
import { useDebounce } from '@/hooks/use-debounce'
import { formatDateTime } from '@/lib/utils'
import { Can } from '@/components/common/can'
import { PageHeader } from '@/components/common/page-header'
import { Pagination } from '@/components/common/pagination'
import { EmptyState, ErrorState, TableSkeletonRows } from '@/components/common/states'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import type { User } from '@/types/api'
import { useRoleOptions, useUsers, useUserStatus } from './api'
import { UserFormDialog } from './user-form-dialog'
import { UserRolesDialog } from './user-roles-dialog'

const ALL = '__all__'

function SortIcon({ sort, column }: { sort: string; column: string }) {
  if (sort === column) return <ArrowUp className="size-3" aria-label="ascendente" />
  if (sort === `-${column}`) return <ArrowDown className="size-3" aria-label="descendente" />
  return null
}

export function UsersPage() {
  const { user: me, can, canAny } = useAuth()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [role, setRole] = useState(ALL)
  const [status, setStatus] = useState(ALL)
  const [sort, setSort] = useState('name')
  const debouncedSearch = useDebounce(search)
  const [formUser, setFormUser] = useState<User | null | undefined>(undefined)
  const [rolesUser, setRolesUser] = useState<User | null>(null)
  const [statusUser, setStatusUser] = useState<User | null>(null)

  const query = useUsers({
    page,
    search: debouncedSearch,
    sort,
    filter: { role: role === ALL ? undefined : role, is_active: status === ALL ? undefined : (status as '1' | '0') },
  })
  const roles = useRoleOptions(canAny(['roles.view', 'users.assign_roles']))
  const toggleStatus = useUserStatus()

  const sortBy = (column: string) => {
    setSort((s) => (s === column ? `-${column}` : column))
    setPage(1)
  }

  const confirmStatus = async () => {
    if (!statusUser) return
    try {
      await toggleStatus.mutateAsync({ id: statusUser.id, is_active: !statusUser.is_active })
      toast.success(statusUser.is_active ? 'Usuario desactivado' : 'Usuario activado')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible cambiar el estado.')
    } finally {
      setStatusUser(null)
    }
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title="Usuarios"
        description="Cuentas de acceso de la institución."
        actions={
          <Can permission="users.create">
            <Button onClick={() => setFormUser(null)}>
              <Plus /> Nuevo usuario
            </Button>
          </Can>
        }
      />

      <Card className="gap-0 py-0">
        <div className="flex flex-col gap-2 border-b p-4 md:flex-row">
          <Input
            type="search"
            placeholder="Buscar por nombre o correo…"
            aria-label="Buscar usuarios"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setPage(1)
            }}
            className="md:max-w-xs"
          />
          <Select value={role} onValueChange={(v) => { setRole(v); setPage(1) }}>
            <SelectTrigger className="md:w-56" aria-label="Filtrar por rol">
              <SelectValue placeholder="Rol" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todos los roles</SelectItem>
              {roles.data?.map((r) => (
                <SelectItem key={r.name} value={r.name}>
                  {r.display_name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
          <Select value={status} onValueChange={(v) => { setStatus(v); setPage(1) }}>
            <SelectTrigger className="md:w-40" aria-label="Filtrar por estado">
              <SelectValue placeholder="Estado" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value={ALL}>Todos</SelectItem>
              <SelectItem value="1">Activos</SelectItem>
              <SelectItem value="0">Inactivos</SelectItem>
            </SelectContent>
          </Select>
        </div>

        {query.isError ? (
          <ErrorState error={query.error} onRetry={() => query.refetch()} />
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>
                  <button className="flex items-center gap-1 uppercase" onClick={() => sortBy('name')}>
                    Nombre <SortIcon sort={sort} column="name" />
                  </button>
                </TableHead>
                <TableHead className="hidden md:table-cell">
                  <button className="flex items-center gap-1 uppercase" onClick={() => sortBy('email')}>
                    Correo <SortIcon sort={sort} column="email" />
                  </button>
                </TableHead>
                <TableHead>Roles</TableHead>
                <TableHead>Estado</TableHead>
                <TableHead className="hidden lg:table-cell">
                  <button className="flex items-center gap-1 uppercase" onClick={() => sortBy('last_login_at')}>
                    Último ingreso <SortIcon sort={sort} column="last_login_at" />
                  </button>
                </TableHead>
                <TableHead className="w-12">
                  <span className="sr-only">Acciones</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {query.isLoading ? (
                <TableSkeletonRows columns={6} />
              ) : query.data?.data.length === 0 ? (
                <TableRow>
                  <TableCell colSpan={6}>
                    <EmptyState title="No se encontraron usuarios" description="Ajuste la búsqueda o los filtros." />
                  </TableCell>
                </TableRow>
              ) : (
                query.data?.data.map((u) => {
                  const isMe = u.id === me?.id
                  const actions = [
                    can('users.update') && { key: 'edit', label: 'Editar', icon: Pencil, run: () => setFormUser(u) },
                    can('users.assign_roles') && !isMe && { key: 'roles', label: 'Roles', icon: ShieldCheck, run: () => setRolesUser(u) },
                    can('users.delete') && !isMe && { key: 'status', label: u.is_active ? 'Desactivar' : 'Activar', icon: Power, run: () => setStatusUser(u) },
                  ].filter(Boolean) as { key: string; label: string; icon: typeof Pencil; run: () => void }[]

                  return (
                    <TableRow key={u.id}>
                      <TableCell className="font-medium">
                        {u.name}
                        {isMe && <span className="text-muted-foreground ml-2 text-xs">(usted)</span>}
                        <div className="text-muted-foreground text-xs md:hidden">{u.email}</div>
                      </TableCell>
                      <TableCell className="text-muted-foreground hidden md:table-cell">{u.email}</TableCell>
                      <TableCell>
                        <div className="flex flex-wrap gap-1">
                          {u.roles?.length ? u.roles.map((r) => <Badge key={r.id} variant="secondary">{r.display_name}</Badge>) : <span className="text-muted-foreground text-xs">Sin rol</span>}
                        </div>
                      </TableCell>
                      <TableCell>{u.is_active ? <Badge variant="success">Activo</Badge> : <Badge variant="destructive">Inactivo</Badge>}</TableCell>
                      <TableCell className="text-muted-foreground hidden lg:table-cell">{formatDateTime(u.last_login_at)}</TableCell>
                      <TableCell>
                        {actions.length > 0 && (
                          <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                              <Button variant="ghost" size="icon" aria-label={`Acciones para ${u.name}`}>
                                <MoreHorizontal />
                              </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                              {actions.map((a) => (
                                <DropdownMenuItem key={a.key} onSelect={a.run} variant={a.key === 'status' && u.is_active ? 'destructive' : 'default'}>
                                  <a.icon /> {a.label}
                                </DropdownMenuItem>
                              ))}
                            </DropdownMenuContent>
                          </DropdownMenu>
                        )}
                      </TableCell>
                    </TableRow>
                  )
                })
              )}
            </TableBody>
          </Table>
        )}
        <Pagination meta={query.data?.meta} onPageChange={setPage} />
      </Card>

      <UserFormDialog open={formUser !== undefined} onOpenChange={(o) => !o && setFormUser(undefined)} user={formUser} />
      <UserRolesDialog user={rolesUser} onOpenChange={(o) => !o && setRolesUser(null)} />
      <AlertDialog open={!!statusUser} onOpenChange={(o) => !o && setStatusUser(null)}>
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{statusUser?.is_active ? 'Desactivar' : 'Activar'} a {statusUser?.name}</AlertDialogTitle>
            <AlertDialogDescription>
              {statusUser?.is_active
                ? 'El usuario perderá el acceso de inmediato y se cerrarán sus sesiones móviles. No se elimina ningún dato.'
                : 'El usuario podrá volver a ingresar con sus credenciales.'}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancelar</AlertDialogCancel>
            <AlertDialogAction onClick={confirmStatus}>Confirmar</AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  )
}
