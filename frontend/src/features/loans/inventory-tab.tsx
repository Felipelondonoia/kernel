import { useState } from 'react'
import { Loader2, Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { useInventory, useLoanActions } from './api'
import { CATEGORY_ICON } from './logic'
import type { InventoryItem, LoanOptions } from './types'

export function InventoryTab({ options }: { options: LoanOptions }) {
  const inv = useInventory(true)
  const [editing, setEditing] = useState<InventoryItem | 'new' | null>(null)
  const [cat, setCat] = useState('all')
  if (inv.isError) return <ErrorState error={inv.error} onRetry={() => inv.refetch()} />
  const rows = (inv.data ?? []).filter((i) => cat === 'all' || i.category === cat)
  const count = (s: string) => (inv.data ?? []).filter((i) => i.status === s).length
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <Choice ariaLabel="Tipo de equipo" className="w-52" value={cat} onChange={setCat} options={[{ value: 'all', label: 'Todos los tipos' }, ...options.categories]} />
        {inv.data && <p className="text-muted-foreground text-sm">{count('available')} disponibles · {count('maintenance')} en mantenimiento · {count('retired')} dados de baja</p>}
        <Button className="ml-auto" onClick={() => setEditing('new')}><Plus /> Agregar equipo</Button>
      </div>
      <Card>
        <CardContent className="p-0">
          {!inv.data ? <Skeleton className="m-4 h-40" /> : rows.length === 0 ? <EmptyState title="No hay equipos registrados" description="Agregue los video beam, portátiles y demás equipos que se prestan." /> : (
            <Table>
              <TableHeader>
                <TableRow><TableHead>Placa</TableHead><TableHead>Equipo</TableHead><TableHead>Sede</TableHead><TableHead>Estado</TableHead><TableHead className="text-right">Préstamos</TableHead><TableHead /></TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((i) => {
                  const Icon = CATEGORY_ICON[i.category] ?? CATEGORY_ICON.other
                  return (
                    <TableRow key={i.id} className={i.status === 'retired' ? 'opacity-60' : undefined}>
                      <TableCell className="font-medium">{i.code}</TableCell>
                      <TableCell>
                        <span className="flex items-center gap-1.5"><Icon className="size-4" aria-hidden /> {i.name}</span>
                        <span className="text-muted-foreground text-xs">{i.category_label}{i.serial && ` · Serie ${i.serial}`}</span>
                      </TableCell>
                      <TableCell>{i.campus?.name ?? '—'}</TableCell>
                      <TableCell>
                        {i.holder ? <Badge variant={i.holder.overdue ? 'destructive' : 'default'}>{i.holder.overdue ? 'Vencido' : 'Prestado'} · {i.holder.name}</Badge>
                          : <Badge variant={i.status === 'available' ? 'success' : i.status === 'maintenance' ? 'secondary' : 'outline'}>{i.status_label}</Badge>}
                        {i.status_note && <p className="text-muted-foreground mt-0.5 max-w-64 text-xs">{i.status_note}</p>}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{i.loans}</TableCell>
                      <TableCell className="text-right"><Button variant="ghost" size="icon" aria-label={`Editar ${i.code}`} onClick={() => setEditing(i)}><Pencil /></Button></TableCell>
                    </TableRow>
                  )
                })}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>
      {editing && <ItemDialog options={options} item={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
    </div>
  )
}

function ItemDialog({ options, item, onClose }: { options: LoanOptions; item: InventoryItem | null; onClose: () => void }) {
  const actions = useLoanActions()
  const [f, setF] = useState({ code: item?.code ?? '', name: item?.name ?? '', category: item?.category ?? 'video_beam', campus_id: item?.campus ? String(item.campus.id) : 'none',
    serial: item?.serial ?? '', description: item?.description ?? '', status: item?.status ?? 'available', status_note: item?.status_note ?? '' })
  const [error, setError] = useState<string | null>(null)
  const set = (k: keyof typeof f) => (v: string) => setF((s) => ({ ...s, [k]: v }))
  const submit = async () => {
    setError(null)
    if (!/^[A-Za-z0-9._-]{1,30}$/.test(f.code.trim())) return setError('Escriba la placa: letras, números, punto o guion.')
    if (f.name.trim().length < 3) return setError('Escriba el nombre del equipo.')
    try {
      await actions.saveItem.mutateAsync({ id: item?.id, code: f.code.trim(), name: f.name.trim(), category: f.category, campus_id: f.campus_id === 'none' ? null : Number(f.campus_id),
        serial: f.serial.trim() || null, description: f.description.trim() || null, status: f.status, status_note: f.status_note.trim() || null })
      toast.success(item ? 'Equipo actualizado.' : 'Equipo agregado.')
      onClose()
    } catch (e) {
      setError(errorText(e))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader><DialogTitle>{item ? `Editar ${item.code}` : 'Agregar equipo'}</DialogTitle></DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          <div><Label htmlFor="it-code">Placa de inventario</Label><Input id="it-code" className="mt-1.5" maxLength={30} value={f.code} onChange={(e) => set('code')(e.target.value)} placeholder="VB-04" /></div>
          <div><Label htmlFor="it-cat">Tipo</Label><Choice id="it-cat" className="mt-1.5 w-full" value={f.category} onChange={set('category')} options={options.categories} /></div>
          <div className="sm:col-span-2"><Label htmlFor="it-name">Nombre</Label><Input id="it-name" className="mt-1.5" maxLength={120} value={f.name} onChange={(e) => set('name')(e.target.value)} placeholder="Video beam Epson PowerLite" /></div>
          <div><Label htmlFor="it-campus">Sede</Label><Choice id="it-campus" className="mt-1.5 w-full" value={f.campus_id} onChange={set('campus_id')} options={[{ value: 'none', label: 'Cualquier sede' }, ...options.campuses.map((c) => ({ value: String(c.id), label: c.name }))]} /></div>
          <div><Label htmlFor="it-serial">Serie (opcional)</Label><Input id="it-serial" className="mt-1.5" maxLength={80} value={f.serial} onChange={(e) => set('serial')(e.target.value)} /></div>
          <div className="sm:col-span-2"><Label htmlFor="it-desc">Descripción (opcional)</Label><Input id="it-desc" className="mt-1.5" maxLength={300} value={f.description} onChange={(e) => set('description')(e.target.value)} placeholder="Incluye control, cable HDMI y maletín" /></div>
          {item && (
            <>
              <div><Label htmlFor="it-status">Estado</Label><Choice id="it-status" className="mt-1.5 w-full" value={f.status} onChange={set('status')} options={options.item_statuses} /></div>
              <div><Label htmlFor="it-note">Nota del estado</Label><Input id="it-note" className="mt-1.5" maxLength={300} value={f.status_note} onChange={(e) => set('status_note')(e.target.value)} /></div>
            </>
          )}
        </div>
        {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Cancelar</Button>
          <Button onClick={submit} disabled={actions.saveItem.isPending}>{actions.saveItem.isPending && <Loader2 className="animate-spin" />} Guardar</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
