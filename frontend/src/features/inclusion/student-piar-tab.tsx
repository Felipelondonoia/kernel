import { ErrorState } from '@/components/common/states'
import { Skeleton } from '@/components/ui/skeleton'
import { usePiar } from './api'
import { PiarView } from './piar-page'

/** Pestaña PIAR de la ficha del estudiante. */
export function StudentPiarTab({ studentId }: { studentId: number }) {
  const query = usePiar(studentId)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-48 w-full" />
  return <PiarView d={query.data} embedded />
}
