import { useState } from 'react'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { useLibraryActions, useRubricLibrary } from './api'
import { RubricEditor } from './rubric-editor'
import { RubricGrid } from './rubric-grid'
import type { Rubric } from './types'

/** Biblioteca de rúbricas del docente para reutilizar en sus actividades. */
export function LibraryTab() {
  const library = useRubricLibrary()
  const { save, remove } = useLibraryActions()
  const [editing, setEditing] = useState<Rubric | null | undefined>(undefined)

  if (library.isError) return <ErrorState error={library.error} onRetry={() => library.refetch()} />
  if (!library.data) return <Skeleton className="h-64 w-full" />
  return (
    <div className="space-y-4">
      <div className="flex justify-end"><Button onClick={() => setEditing(null)}><Plus /> Nueva rúbrica</Button></div>
      {library.data.rubrics.length === 0 && <Card><EmptyState title="Su biblioteca está vacía" description="Cree rúbricas aquí o guarde en la biblioteca la rúbrica de una actividad para reutilizarla." /></Card>}
      {library.data.rubrics.map((r) => (
        <Card key={r.id}>
          <CardHeader className="flex flex-row items-start justify-between gap-3">
            <div>
              <CardTitle>{r.title}</CardTitle>
              {r.description && <p className="text-muted-foreground mt-1 text-sm">{r.description}</p>}
            </div>
            <div className="flex gap-1">
              <Button variant="ghost" size="icon" aria-label={`Editar ${r.title}`} onClick={() => setEditing(r)}><Pencil /></Button>
              <Button variant="ghost" size="icon" aria-label={`Eliminar ${r.title}`} onClick={async () => {
                try {
                  await remove.mutateAsync(r.id)
                  toast.success('Rúbrica eliminada.')
                } catch (e) {
                  toast.error(errorText(e))
                }
              }}><Trash2 /></Button>
            </div>
          </CardHeader>
          <CardContent><RubricGrid rubric={r} /></CardContent>
        </Card>
      ))}
      <RubricEditor
        open={editing !== undefined}
        onOpenChange={(o) => !o && setEditing(undefined)}
        initial={editing ? { title: editing.title, description: editing.description, levels: editing.levels, criteria: editing.criteria } : null}
        defaultLevels={library.data.defaultLevels}
        title={editing ? 'Editar rúbrica' : 'Nueva rúbrica'}
        onSave={async (input) => {
          await save.mutateAsync({ ...input, id: editing?.id })
          toast.success('Rúbrica guardada en su biblioteca.')
        }}
      />
    </div>
  )
}
