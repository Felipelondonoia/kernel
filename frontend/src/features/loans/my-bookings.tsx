import { useState } from 'react'
import { toast } from 'sonner'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { errorText } from '@/lib/api-errors'
import { useLoanActions, useMyBookings } from './api'
import { BookingWhat, StatusBadge } from './booking-parts'

export function MyBookings() {
  const query = useMyBookings()
  const actions = useLoanActions()
  const [showPast, setShowPast] = useState(false)
  const cancel = async (id: number) => {
    try {
      await actions.cancel.mutateAsync({ id, reason: null })
      toast.success('Reserva cancelada.')
    } catch (e) {
      toast.error(errorText(e))
    }
  }
  return (
    <Card className="self-start">
      <CardHeader><CardTitle className="text-base">Mis reservas</CardTitle></CardHeader>
      <CardContent className="space-y-3">
        {query.isError && <ErrorState error={query.error} onRetry={() => query.refetch()} />}
        {!query.data && !query.isError && <Skeleton className="h-40 w-full" />}
        {query.data && query.data.upcoming.length === 0 && <EmptyState title="No tiene reservas próximas" />}
        {query.data && query.data.upcoming.length > 0 && (
          <ul className="divide-y" aria-label="Próximas reservas">
            {query.data.upcoming.map((b) => (
              <li key={b.id} className="flex items-start gap-2 py-2.5 first:pt-0">
                <BookingWhat b={b} />
                <div className="ml-auto flex shrink-0 flex-col items-end gap-1.5">
                  <StatusBadge b={b} />
                  {b.can.cancel && <Button variant="ghost" size="sm" className="h-7" onClick={() => cancel(b.id)} aria-label={`Cancelar reserva del ${b.date} ${b.start}`}>Cancelar</Button>}
                </div>
              </li>
            ))}
          </ul>
        )}
        {query.data && query.data.past.length > 0 && (
          <div>
            <Button variant="link" size="sm" className="px-0" onClick={() => setShowPast((s) => !s)}>{showPast ? 'Ocultar anteriores' : `Ver anteriores (${query.data.past.length})`}</Button>
            {showPast && (
              <ul className="divide-y" aria-label="Reservas anteriores">
                {query.data.past.map((b) => (
                  <li key={b.id} className="flex items-start gap-2 py-2.5">
                    <div className="min-w-0 flex-1">
                      <BookingWhat b={b} />
                      {b.return_condition === 'issue' && <p className="text-destructive text-xs">Novedad: {b.return_notes}</p>}
                      {b.cancel_reason && <p className="text-muted-foreground text-xs">Motivo: {b.cancel_reason}</p>}
                    </div>
                    <StatusBadge b={b} />
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  )
}
