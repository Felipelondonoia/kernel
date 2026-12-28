import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { CheckCircle2, CircleAlert, Loader2, ShieldCheck, Sparkles } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { Choice } from '@/components/common/choice'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { cn } from '@/lib/utils'
import { useAiSettings, useAiUsage, useSaveAiSettings } from './api'
import type { AiFeature, AiSettings, AiStatus, AiTemplateInfo, AiUsage } from './types'

const usd = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'USD', minimumFractionDigits: 2, maximumFractionDigits: 4 })
const cop = new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 })
const int = new Intl.NumberFormat('es-CO')
const dt = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })

const DECISION = { pending: ['Sin decidir', 'outline'], accepted: ['Usado', 'success'], discarded: ['Descartado', 'secondary'] } as const
const ERRORS: Record<string, string> = {
  refused: 'El modelo no lo redactó', invalid_output: 'Respuesta inválida', rate_limited: 'Límite del proveedor', no_credit: 'Cuenta sin saldo', model_unavailable: 'Modelo no disponible', unavailable: 'Proveedor no disponible',
  auth_failed: 'Llave inválida', provider_error: 'Error del proveedor', not_configured: 'Sin configurar',
}

/** Últimos 12 meses en formato AAAA-MM. */
function months(): { value: string; label: string }[] {
  const fmt = new Intl.DateTimeFormat('es-CO', { month: 'long', year: 'numeric' })
  const now = new Date()
  return Array.from({ length: 12 }, (_, i) => {
    const d = new Date(now.getFullYear(), now.getMonth() - i, 1)
    return { value: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`, label: fmt.format(d) }
  })
}

/** Motor de IA: estado, consumo y costos, bitácora de generaciones y ajustes de la institución. */
export function AiPage() {
  const [params, setParams] = useSearchParams()
  const view = params.get('vista') === 'ajustes' ? 'ajustes' : 'consumo'
  const settings = useAiSettings()

  return (
    <div className="space-y-4">
      <PageHeader title="Motor de IA" description="Borradores con IA para planeación, evaluación, boletines, comisión y PIAR. Toda propuesta la revisa y aprueba una persona." />
      {settings.isError ? <ErrorState error={settings.error} onRetry={() => settings.refetch()} /> : !settings.data ? <Skeleton className="h-28 w-full" /> : <StatusCard s={settings.data.status} />}
      <div role="tablist" aria-label="Secciones del motor de IA" className="bg-muted inline-flex gap-1 rounded-lg p-1">
        {([['consumo', 'Consumo y bitácora'], ['ajustes', 'Ajustes y plantillas']] as const).map(([k, label]) => (
          <button key={k} role="tab" aria-selected={view === k} onClick={() => setParams({ vista: k })}
            className={cn('rounded-md px-3 py-1.5 text-sm', view === k ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground hover:text-foreground')}>{label}</button>
        ))}
      </div>
      {view === 'consumo' ? <UsageView /> : settings.data && <SettingsView settings={settings.data.settings} templates={settings.data.templates} canManage={settings.data.can_manage} />}
    </div>
  )
}

function StatusCard({ s }: { s: AiStatus }) {
  const pct = s.monthly_budget_usd > 0 ? Math.min(100, (s.month_spent_usd / s.monthly_budget_usd) * 100) : 100
  const ok = s.configured && s.enabled && s.month_spent_usd < s.monthly_budget_usd
  return (
    <Card className="py-4">
      <CardContent className="grid gap-4 px-5 sm:grid-cols-[1fr_auto]">
        <div className="space-y-1.5">
          <div className="flex flex-wrap items-center gap-2">
            {ok ? <CheckCircle2 className="size-5 text-emerald-600" aria-hidden /> : <CircleAlert className="size-5 text-amber-600" aria-hidden />}
            <span className="font-medium">{!s.configured ? 'Sin configurar' : !s.enabled ? 'Desactivado en la institución' : ok ? 'Disponible' : 'En pausa: se agotó el presupuesto del mes'}</span>
            {s.simulated && <Badge variant="outline">Proveedor simulado</Badge>}
          </div>
          <p className="text-muted-foreground text-sm">
            {!s.configured ? `Falta la llave de API del proveedor (${s.provider === 'openai' ? 'OPENAI_API_KEY' : 'ANTHROPIC_API_KEY'} en el archivo .env del servidor). Mientras tanto los botones de IA aparecen deshabilitados.`
              : s.simulated ? 'Entorno de pruebas: las respuestas son de ejemplo y no tienen costo.'
              : <>Proveedor: {s.provider === 'openai' ? 'OpenAI' : 'Anthropic (Claude)'} · modelo <code className="text-xs">{s.model}</code></>}
          </p>
          <p className="text-muted-foreground flex items-center gap-1.5 text-xs"><ShieldCheck className="size-3.5" aria-hidden /> Antes de enviar, se reemplazan nombres y documentos de estudiantes por etiquetas; no se envían diagnósticos ni archivos. El texto generado no se almacena en la bitácora.</p>
        </div>
        <div className="min-w-56 space-y-1.5">
          <div className="flex justify-between text-sm"><span className="text-muted-foreground">Gasto del mes</span><span className="font-medium tabular-nums">{usd.format(s.month_spent_usd)} / {usd.format(s.monthly_budget_usd)}</span></div>
          <div className="bg-muted h-2 overflow-hidden rounded-full" role="meter" aria-label="Presupuesto usado" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(pct)}>
            <div className={cn('h-full rounded-full', pct >= 90 ? 'bg-rose-600' : pct >= 70 ? 'bg-amber-500' : 'bg-emerald-600')} style={{ width: `${pct}%` }} />
          </div>
          <p className="text-muted-foreground text-xs">Al llegar al tope, la IA queda en pausa hasta el mes siguiente.</p>
        </div>
      </CardContent>
    </Card>
  )
}

function UsageView() {
  const [month, setMonth] = useState(months()[0].value)
  const [feature, setFeature] = useState<string>('')
  const [page, setPage] = useState(1)
  const q = useAiUsage({ month, feature: feature || undefined, page })
  const u = q.data

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1.5">
          <Label htmlFor="ai-month">Mes</Label>
          <Choice id="ai-month" value={month} onChange={(v) => { setMonth(v); setPage(1) }} options={months()} className="w-48" />
        </div>
        {u && (
          <div className="space-y-1.5">
            <Label htmlFor="ai-feature">Función</Label>
            <Choice id="ai-feature" value={feature || 'all'} onChange={(v) => { setFeature(v === 'all' ? '' : v); setPage(1) }}
              options={[{ value: 'all', label: 'Todas' }, ...u.by_feature.map((f) => ({ value: f.feature, label: f.label }))]} className="w-60" />
          </div>
        )}
      </div>
      {q.isError ? <ErrorState error={q.error} onRetry={() => q.refetch()} /> : !u ? <Skeleton className="h-80 w-full" /> : <Usage u={u} onPage={setPage} />}
    </div>
  )
}

function Usage({ u, onPage }: { u: AiUsage; onPage: (p: number) => void }) {
  const s = u.summary
  const acceptance = s.accepted + s.discarded > 0 ? Math.round((s.accepted / (s.accepted + s.discarded)) * 100) : null
  return (
    <div className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-4">
        <Tile label="Borradores generados" value={int.format(s.completed)} detail={s.failed ? `${s.failed} fallidos` : undefined} />
        <Tile label="Usados por los docentes" value={acceptance === null ? '—' : `${acceptance} %`} detail={`${s.accepted} usados · ${s.discarded} descartados`} />
        <Tile label="Tokens" value={int.format(s.tokens)} />
        <Tile label="Costo del mes" value={usd.format(s.cost_usd)} detail={`≈ ${cop.format(s.cost_cop)} (a ${int.format(s.cop_per_usd)} COP/USD)`} />
      </div>
      {u.by_feature.length > 0 && (
        <Card className="py-0">
          <CardContent className="p-0">
            <Table>
              <TableHeader><TableRow><TableHead>Función</TableHead><TableHead className="text-right">Generados</TableHead><TableHead className="text-right">Usados</TableHead><TableHead className="text-right">Descartados</TableHead><TableHead className="text-right">Fallidos</TableHead><TableHead className="text-right">Costo</TableHead></TableRow></TableHeader>
              <TableBody>
                {u.by_feature.map((f) => (
                  <TableRow key={f.feature}>
                    <TableCell>{f.label}</TableCell>
                    <TableCell className="text-right tabular-nums">{f.completed}</TableCell>
                    <TableCell className="text-right tabular-nums">{f.accepted}</TableCell>
                    <TableCell className="text-right tabular-nums">{f.discarded}</TableCell>
                    <TableCell className="text-right tabular-nums">{f.failed}</TableCell>
                    <TableCell className="text-right tabular-nums">{usd.format(Number(f.cost_usd))}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      )}
      <Card className="py-0">
        <CardHeader className="pt-4"><CardTitle className="text-base">Bitácora de generaciones</CardTitle><CardDescription>Quién generó qué, con qué plantilla y a qué costo. No se guarda el texto enviado ni el recibido.</CardDescription></CardHeader>
        <CardContent className="p-0">
          {u.generations.length === 0 ? <EmptyState title="Sin generaciones en este mes" /> : (
            <div className="overflow-x-auto">
              <Table className="text-sm">
                <TableHeader><TableRow><TableHead>Fecha</TableHead><TableHead>Persona</TableHead><TableHead>Función</TableHead><TableHead>Plantilla</TableHead><TableHead>Resultado</TableHead><TableHead className="text-right">Datos protegidos</TableHead><TableHead className="text-right">Tokens</TableHead><TableHead className="text-right">Tiempo</TableHead><TableHead className="text-right">Costo</TableHead></TableRow></TableHeader>
                <TableBody>
                  {u.generations.map((g) => (
                    <TableRow key={g.id}>
                      <TableCell className="whitespace-nowrap">{dt.format(new Date(g.created_at))}</TableCell>
                      <TableCell>{g.user ?? '—'}</TableCell>
                      <TableCell>{g.label}</TableCell>
                      <TableCell><code className="text-xs">{g.template_version}</code></TableCell>
                      <TableCell>
                        {g.status === 'failed'
                          ? <Badge variant="destructive">{ERRORS[g.error_code ?? ''] ?? 'Fallida'}</Badge>
                          : <Badge variant={DECISION[g.decision][1]}>{DECISION[g.decision][0]}</Badge>}
                      </TableCell>
                      <TableCell className="text-right tabular-nums">{g.anonymized_count}</TableCell>
                      <TableCell className="text-right tabular-nums">{int.format(g.tokens)}</TableCell>
                      <TableCell className="text-right tabular-nums">{g.duration_ms ? `${(g.duration_ms / 1000).toFixed(1)} s` : '—'}</TableCell>
                      <TableCell className="text-right tabular-nums">{usd.format(Number(g.cost_usd))}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
          {u.meta.last_page > 1 && (
            <div className="flex items-center justify-end gap-2 border-t p-3 text-sm">
              <span className="text-muted-foreground">Página {u.meta.current_page} de {u.meta.last_page}</span>
              <Button size="sm" variant="outline" disabled={u.meta.current_page <= 1} onClick={() => onPage(u.meta.current_page - 1)}>Anterior</Button>
              <Button size="sm" variant="outline" disabled={u.meta.current_page >= u.meta.last_page} onClick={() => onPage(u.meta.current_page + 1)}>Siguiente</Button>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  )
}

function SettingsView({ settings, templates, canManage }: { settings: AiSettings; templates: AiTemplateInfo[]; canManage: boolean }) {
  const [s, setS] = useState<AiSettings>(settings)
  const [budget, setBudget] = useState(String(settings.monthly_budget_usd))
  const save = useSaveAiSettings()
  const budgetNum = Number(budget.replace(',', '.'))
  const budgetError = !Number.isFinite(budgetNum) || budgetNum < 0 || budgetNum > 10000 ? 'Ingrese un valor entre 0 y 10.000 dólares.' : null

  const submit = async () => {
    if (budgetError) return
    try {
      const r = await save.mutateAsync({ ...s, monthly_budget_usd: budgetNum })
      toast.success(r.message)
    } catch (e) {
      toast.error(errorText(e))
    }
  }

  return (
    <div className="grid gap-4 lg:grid-cols-[1fr_1fr]">
      <Card>
        <CardHeader><CardTitle className="text-base">Ajustes de la institución</CardTitle>{!canManage && <CardDescription>Solo la administración de la plataforma puede cambiarlos.</CardDescription>}</CardHeader>
        <CardContent className="space-y-4">
          <label className="flex items-center justify-between gap-3">
            <span><span className="font-medium">Usar IA en la institución</span><span className="text-muted-foreground block text-xs">Si se apaga, ningún botón de IA funciona.</span></span>
            <Switch checked={s.enabled} disabled={!canManage} onCheckedChange={(v) => setS({ ...s, enabled: v })} aria-label="Usar IA en la institución" />
          </label>
          <div className="space-y-2 border-t pt-3">
            <p className="text-sm font-medium">Funciones</p>
            {templates.map((t) => (
              <label key={t.key} className="flex items-center justify-between gap-3 text-sm">
                <span>{t.label} <span className="text-muted-foreground text-xs">· {t.module}</span></span>
                <Switch checked={s.features[t.key as AiFeature] ?? true} disabled={!canManage || !s.enabled} aria-label={t.label}
                  onCheckedChange={(v) => setS({ ...s, features: { ...s.features, [t.key]: v } })} />
              </label>
            ))}
          </div>
          <div className="border-t pt-3">
            <Label htmlFor="ai-budget">Presupuesto mensual (USD)</Label>
            <Input id="ai-budget" inputMode="decimal" value={budget} disabled={!canManage} onChange={(e) => setBudget(e.target.value)} aria-invalid={!!budgetError} className="mt-1.5 w-40 tabular-nums" />
            {budgetError ? <p className="text-destructive mt-1 text-xs">{budgetError}</p> : <p className="text-muted-foreground mt-1 text-xs">Un borrador cuesta entre 1 y 10 centavos de dólar, según la función.</p>}
          </div>
          {canManage && <div className="flex justify-end"><Button onClick={submit} disabled={save.isPending || !!budgetError}>{save.isPending && <Loader2 className="animate-spin" />} Guardar ajustes</Button></div>}
        </CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle className="text-base">Plantillas de instrucciones</CardTitle><CardDescription>Cada borrador registra la plantilla y la versión con que se generó.</CardDescription></CardHeader>
        <CardContent>
          <ul className="space-y-3">
            {templates.map((t) => (
              <li key={t.key} className="flex gap-3">
                <Sparkles className="mt-0.5 size-4 shrink-0 text-violet-600" aria-hidden />
                <div className="text-sm">
                  <div className="font-medium">{t.label} <code className="text-muted-foreground text-xs">{t.key}@{t.version}</code></div>
                  <p className="text-muted-foreground">{t.description}</p>
                </div>
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>
    </div>
  )
}

function Tile({ label, value, detail }: { label: string; value: string; detail?: string }) {
  return (
    <div className="rounded-lg border p-3">
      <div className="text-2xl font-semibold tabular-nums">{value}</div>
      <div className="text-muted-foreground text-xs">{label}{detail && ` · ${detail}`}</div>
    </div>
  )
}
