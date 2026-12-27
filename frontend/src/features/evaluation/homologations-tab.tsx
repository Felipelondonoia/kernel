import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Plus, Search } from 'lucide-react'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/features/auth/use-auth'
import { useStudents } from '@/features/students/api'
import { useHomologations } from './api'
import { formatDate } from './logic'

/** Estudiantes trasladados con notas homologadas, y búsqueda para registrar una nueva homologación. */
export function HomologationsTab() {
  const { can } = useAuth()
  const [search, setSearch] = useState('')
  const [picking, setPicking] = useState(false)
  const list = useHomologations(search)

  if (list.isError) return <ErrorState error={list.error} onRetry={() => list.refetch()} />
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="relative w-full max-w-sm">
          <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
          <Input aria-label="Buscar homologaciones" placeholder="Buscar estudiante, grupo o colegio de origen" value={search} onChange={(e) => setSearch(e.target.value)} className="pl-8" />
        </div>
        {can('evaluation.homologate') && <Button onClick={() => setPicking(true)}><Plus /> Registrar homologación</Button>}
      </div>
      {!list.data ? <Skeleton className="h-48 w-full" /> : list.data.length === 0 ? (
        <Card><EmptyState title="No hay notas homologadas" description="Cuando llega un estudiante trasladado, registre aquí las notas de los cortes que cursó en el colegio de origen, con su soporte." /></Card>
      ) : (
        <Card className="py-0">
          <CardContent className="p-0">
            <table className="w-full text-sm" aria-label="Homologaciones">
              <thead className="bg-muted/60 text-left">
                <tr>
                  <th scope="col" className="px-4 py-2 font-medium">Estudiante</th>
                  <th scope="col" className="px-3 py-2 font-medium">Colegio de origen</th>
                  <th scope="col" className="px-3 py-2 font-medium">Cortes</th>
                  <th scope="col" className="hidden px-3 py-2 font-medium md:table-cell">Registró</th>
                </tr>
              </thead>
              <tbody>
                {list.data.map((r) => (
                  <tr key={r.student_id} className="border-t">
                    <td className="px-4 py-2"><Link to={`/evaluacion/homologaciones/${r.student_id}`} className="font-medium hover:underline">{r.student}</Link> <span className="text-muted-foreground">· {r.group}</span></td>
                    <td className="px-3 py-2">{r.origin_institution}<div className="text-muted-foreground text-xs">{r.support}</div></td>
                    <td className="px-3 py-2">{r.cortes.join(', ')} <span className="text-muted-foreground text-xs">· {r.subjects} asignaturas</span></td>
                    <td className="text-muted-foreground hidden px-3 py-2 md:table-cell">{r.recorded_by ?? '—'} · {formatDate(r.updated_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </CardContent>
        </Card>
      )}
      {picking && <StudentPicker onClose={() => setPicking(false)} />}
    </div>
  )
}

function StudentPicker({ onClose }: { onClose: () => void }) {
  const [q, setQ] = useState('')
  const navigate = useNavigate()
  const students = useStudents({ search: q, per_page: 8, filter: { enrollment: 'enrolled' } })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Registrar homologación</DialogTitle>
          <DialogDescription>Busque al estudiante trasladado por nombre o documento.</DialogDescription>
        </DialogHeader>
        <Input autoFocus aria-label="Buscar estudiante" placeholder="Nombre o documento" value={q} onChange={(e) => setQ(e.target.value)} />
        <ul className="max-h-72 divide-y overflow-y-auto rounded-lg border" aria-label="Estudiantes encontrados">
          {(students.data?.data ?? []).map((s) => (
            <li key={s.id}>
              <button type="button" className="hover:bg-muted w-full px-3 py-2 text-left text-sm" onClick={() => navigate(`/evaluacion/homologaciones/${s.id}`)}>
                {s.full_name} <span className="text-muted-foreground">· {s.enrollment?.group?.code ?? 'sin grupo'} · {s.student_code}</span>
              </button>
            </li>
          ))}
          {students.data && students.data.data.length === 0 && <li className="text-muted-foreground px-3 py-4 text-center text-sm">Sin resultados.</li>}
        </ul>
      </DialogContent>
    </Dialog>
  )
}
