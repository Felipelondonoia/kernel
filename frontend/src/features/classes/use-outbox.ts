import { useCallback, useEffect, useState, useSyncExternalStore } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { flushOutbox, outbox } from './offline'

function useOnline() {
  return useSyncExternalStore(
    (cb) => {
      window.addEventListener('online', cb)
      window.addEventListener('offline', cb)
      return () => {
        window.removeEventListener('online', cb)
        window.removeEventListener('offline', cb)
      }
    },
    () => navigator.onLine,
  )
}

/** Pendientes de sincronizar del usuario y envío automático al recuperar la conexión. */
export function useOutbox(userId: number | undefined) {
  const items = useSyncExternalStore(outbox.subscribe, outbox.items)
  const online = useOnline()
  const qc = useQueryClient()
  const [syncing, setSyncing] = useState(false)
  const mine = items.filter((i) => i.userId === userId)

  const sync = useCallback(async () => {
    if (!userId || outbox.items().every((i) => i.userId !== userId)) return
    setSyncing(true)
    try {
      const r = await flushOutbox(userId)
      if (r.sent > 0) {
        toast.success(r.sent === 1 ? 'Se sincronizó 1 registro guardado sin conexión.' : `Se sincronizaron ${r.sent} registros guardados sin conexión.`)
        qc.invalidateQueries({ queryKey: ['classes'] })
      }
      r.failed.forEach((f) => toast.error(`No se pudo sincronizar: ${f.message}`))
    } finally {
      setSyncing(false)
    }
  }, [userId, qc])

  useEffect(() => {
    if (online) void Promise.resolve().then(sync)
  }, [online, sync])

  return { pending: mine, online, syncing, sync }
}
