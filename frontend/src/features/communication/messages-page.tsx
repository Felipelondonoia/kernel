import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { ArrowLeft, Check, CheckCheck, Clock, Loader2, MessageSquarePlus, Send, Settings2 } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { useAuth } from '@/features/auth/use-auth'
import { errorText } from '@/lib/api-errors'
import { cn, initials } from '@/lib/utils'
import { useConversations, useSendMessage, useThread } from './api'
import { longDate, relative } from './format'
import { NewMessageDialog } from './new-message-dialog'
import { OfficeHoursDialog } from './office-hours-dialog'
import type { Thread } from './types'

export function MessagesPage() {
  const { user } = useAuth()
  const isFamily = !!user?.roles.some((r) => r.name === 'acudiente')
  const [params, setParams] = useSearchParams()
  const selected = Number(params.get('c')) || undefined
  const list = useConversations()
  const [composing, setComposing] = useState(false)
  const [hours, setHours] = useState(false)
  const select = (id?: number) => setParams(id ? { c: String(id) } : {}, { replace: !id })

  return (
    <div className="space-y-4">
      <PageHeader title="Mensajes" description={isFamily ? 'Converse con los docentes y la institución sobre sus hijos.' : 'Converse con las familias de sus estudiantes.'}
        actions={
          <div className="flex gap-2">
            {!isFamily && <Button variant="outline" onClick={() => setHours(true)}><Settings2 /> Horario de atención</Button>}
            <Button onClick={() => setComposing(true)}><MessageSquarePlus /> Nuevo mensaje</Button>
          </div>
        } />
      <Card className="grid h-[calc(100svh-13rem)] min-h-[28rem] grid-cols-1 gap-0 overflow-hidden py-0 lg:grid-cols-[20rem_1fr]">
        <aside className={cn('min-h-0 overflow-y-auto border-r', selected && 'hidden lg:block')} aria-label="Conversaciones">
          {list.isError ? <ErrorState error={list.error} onRetry={() => list.refetch()} />
            : !list.data ? <div className="space-y-2 p-3">{[0, 1, 2].map((i) => <Skeleton key={i} className="h-14" />)}</div>
            : list.data.length === 0 ? <EmptyState title="Sin conversaciones" description="Use «Nuevo mensaje» para escribir." />
            : (
              <ul className="divide-y">
                {list.data.map((c) => (
                  <li key={c.id}>
                    <button type="button" onClick={() => select(c.id)} aria-current={selected === c.id ? 'true' : undefined}
                      className={cn('hover:bg-muted/60 flex w-full gap-3 px-3 py-3 text-left', selected === c.id && 'bg-primary/5')}>
                      <span className="bg-muted flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold">{initials(c.other.name)}</span>
                      <span className="min-w-0 flex-1">
                        <span className="flex items-baseline gap-2">
                          <span className={cn('truncate text-sm', c.unread ? 'font-semibold' : 'font-medium')}>{c.other.name}</span>
                          <span className="text-muted-foreground ml-auto shrink-0 text-[11px]">{relative(c.last_message_at)}</span>
                        </span>
                        <span className="text-muted-foreground block truncate text-xs">Sobre {c.student.name}{c.student.group ? ` · ${c.student.group}` : ''}</span>
                        <span className="flex items-center gap-2">
                          <span className={cn('truncate text-xs', c.unread ? 'text-foreground' : 'text-muted-foreground')}>{c.last_message?.mine && 'Usted: '}{c.last_message?.body}</span>
                          {c.unread > 0 && <span className="bg-primary text-primary-foreground ml-auto rounded-full px-1.5 text-[10px] font-semibold" aria-label={`${c.unread} sin leer`}>{c.unread}</span>}
                        </span>
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
        </aside>
        <section className={cn('flex min-h-0 flex-col', !selected && 'hidden lg:flex')} aria-label="Conversación">
          {selected ? <ThreadView id={selected} onBack={() => select()} /> : <EmptyState title="Elija una conversación" />}
        </section>
      </Card>
      {composing && <NewMessageDialog isFamily={isFamily} onClose={() => setComposing(false)} onCreated={(id) => { setComposing(false); select(id); toast.success('Mensaje enviado.') }} />}
      {hours && <OfficeHoursDialog onClose={() => setHours(false)} />}
    </div>
  )
}

function ThreadView({ id, onBack }: { id: number; onBack: () => void }) {
  const thread = useThread(id)
  const t = thread.data
  const bottom = useRef<HTMLDivElement>(null)
  const count = t?.messages.length ?? 0
  useEffect(() => {
    bottom.current?.scrollIntoView({ block: 'end' })
  }, [count, id])

  if (thread.isError) return <ErrorState error={thread.error} onRetry={() => thread.refetch()} />
  if (!t || t.id !== id) return <div className="space-y-3 p-4"><Skeleton className="h-10" /><Skeleton className="h-24" /></div>

  return (
    <>
      <header className="flex items-center gap-3 border-b px-4 py-3">
        <Button variant="ghost" size="icon" className="lg:hidden" onClick={onBack} aria-label="Volver a conversaciones"><ArrowLeft /></Button>
        <div className="min-w-0">
          <h2 className="truncate text-sm font-semibold">{t.other.name}</h2>
          <p className="text-muted-foreground truncate text-xs">
            Sobre <Link className="hover:underline" to={`/estudiantes/${t.student.id}`}>{t.student.name}</Link>{t.student.group ? ` · ${t.student.group}` : ''}
          </p>
        </div>
      </header>
      {t.side === 'family' && t.staff_hours.text && (
        <div className={cn('flex gap-2 border-b px-4 py-2 text-xs', t.staff_hours.within === false ? 'bg-amber-500/10 text-amber-800 dark:text-amber-300' : 'text-muted-foreground')}>
          <Clock className="mt-0.5 size-3.5 shrink-0" />
          <span>
            {t.staff_hours.within === false ? 'Fuera del horario de atención. ' : 'Horario de atención: '}
            {t.staff_hours.within === false ? `Atiende: ${t.staff_hours.text}. Su mensaje llega ahora y se responde en ese horario.` : t.staff_hours.text}
            {t.staff_hours.within === false && t.staff_hours.away_message && <span className="block italic">«{t.staff_hours.away_message}»</span>}
          </span>
        </div>
      )}
      <ol className="min-h-0 flex-1 space-y-2 overflow-y-auto px-4 py-4" aria-label="Mensajes">
        {t.messages.map((m, i) => {
          const sep = i === 0 || t.messages[i - 1].at.slice(0, 10) !== m.at.slice(0, 10)
          return (
            <li key={m.id}>
              {sep && <p className="text-muted-foreground my-3 text-center text-[11px] first-letter:uppercase">{longDate(m.at)}</p>}
              <div className={cn('flex', m.mine ? 'justify-end' : 'justify-start')}>
                <div className={cn('max-w-[85%] rounded-2xl px-3 py-2 text-sm whitespace-pre-wrap shadow-xs sm:max-w-[70%]',
                  m.mine ? 'bg-primary text-primary-foreground rounded-br-sm' : 'bg-muted rounded-bl-sm')}>
                  {m.body}
                  <span className={cn('mt-1 flex items-center justify-end gap-1 text-[10px]', m.mine ? 'text-primary-foreground/80' : 'text-muted-foreground')}>
                    {new Intl.DateTimeFormat('es-CO', { hour: 'numeric', minute: '2-digit' }).format(new Date(m.at))}
                    {m.mine && (m.read ? <><CheckCheck className="size-3.5" aria-hidden /> <span>Leído</span></> : <Check className="size-3.5" aria-label="Enviado" />)}
                  </span>
                </div>
              </div>
            </li>
          )
        })}
        <div ref={bottom} />
      </ol>
      <Composer thread={t} />
    </>
  )
}

function Composer({ thread }: { thread: Thread }) {
  const send = useSendMessage(thread.id)
  const [text, setText] = useState('')
  if (!thread.can_send) {
    return <p className="text-muted-foreground border-t px-4 py-3 text-sm">Ya no puede escribir en esta conversación porque cambió su vínculo con el estudiante.</p>
  }
  async function submit(e?: React.FormEvent) {
    e?.preventDefault()
    const body = text.trim()
    if (!body) return
    try {
      await send.mutateAsync(body)
      setText('')
    } catch (err) {
      toast.error(errorText(err))
    }
  }
  return (
    <form onSubmit={submit} className="flex items-end gap-2 border-t p-3">
      <Textarea aria-label="Escriba un mensaje" placeholder="Escriba un mensaje" rows={1} maxLength={2000} value={text}
        className="max-h-40 min-h-10 resize-none"
        onChange={(e) => setText(e.target.value)}
        onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); void submit() } }} />
      <Button type="submit" size="icon" aria-label="Enviar" disabled={send.isPending || !text.trim()}>{send.isPending ? <Loader2 className="animate-spin" /> : <Send />}</Button>
    </form>
  )
}
