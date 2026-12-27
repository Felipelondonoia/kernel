import { Link } from 'react-router'
import { Bar, BarChart, CartesianGrid, Cell, LabelList, Line, LineChart, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Info } from 'lucide-react'
import { EmptyState, ErrorState } from '@/components/common/states'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useOverview } from './api'
import { levelColor, num, pct } from './logic'
import { Meter, RiskIcon } from './risk'
import type { Filters, Overview, Stats } from './types'

const tooltipStyle = { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 8, color: 'var(--popover-foreground)', fontSize: 12 }
const axisTick = { fontSize: 11, fill: 'var(--muted-foreground)' }

/** Tablero: indicadores del corte, evolución entre cortes, desempeños y mortalidad académica por grupo, asignatura y docente. */
export function DashboardTab({ filters, alertsHref }: { filters: Filters; alertsHref: (risk: string) => string }) {
  const query = useOverview(filters)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  const d = query.data
  if (d.kpis.students === 0) return <Card><EmptyState title="No hay estudiantes en este filtro" description="Cambie el nivel o el grupo." /></Card>
  const dec = d.scale.decimals

  return (
    <div className="space-y-4">
      {d.partial && (
        <p className="text-muted-foreground flex items-center gap-2 text-sm">
          <Info className="size-4" aria-hidden /> {d.assessment_period.name} sigue abierto: las cifras usan las notas registradas hasta hoy.
        </p>
      )}
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Kpi label="Promedio del corte" value={num(d.kpis.average, dec)} detail={`${d.kpis.graded} notas de asignatura · aprueba con ${num(d.scale.passing_score, dec)}`} />
        <Kpi label="Estudiantes con alguna asignatura en Bajo" value={pct(d.kpis.failing_students_pct)} detail={`${d.kpis.failing_students} de ${d.kpis.students} estudiantes · ${d.kpis.failing} notas en Bajo`} />
        <Kpi label="Asistencia" value={pct(d.kpis.attendance_pct)} detail={d.kpis.classes ? `${d.kpis.absences} fallas sin excusa en ${d.kpis.classes} registros` : 'Sin asistencia registrada en el corte'} />
        {d.kpis.cases ? (
          <Kpi label="Situaciones de convivencia" value={String(d.kpis.cases.total)} detail={`Tipo I: ${d.kpis.cases.type_1} · Tipo II: ${d.kpis.cases.type_2} · Tipo III: ${d.kpis.cases.type_3}`} />
        ) : (
          <Kpi label="Estudiantes" value={String(d.kpis.students)} detail="En sus asignaturas y grupos" />
        )}
      </div>

      <Card className="gap-3 py-5">
        <CardHeader className="px-5">
          <CardTitle className="text-base">Semáforo de riesgo</CardTitle>
          <CardDescription>{d.kpis.risk.attended} estudiantes con alerta ya tienen seguimiento registrado.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-2 px-5 sm:grid-cols-3">
          {(['red', 'yellow', 'green'] as const).map((r) => (
            <Link key={r} to={alertsHref(r)} className="hover:bg-muted/50 flex items-center gap-3 rounded-lg border p-3 transition-colors">
              <RiskIcon risk={r} className="size-6" />
              <div>
                <div className="text-2xl font-semibold tabular-nums">{d.kpis.risk[r]}</div>
                <div className="text-muted-foreground text-xs">{r === 'red' ? 'Riesgo alto' : r === 'yellow' ? 'En observación' : 'Sin alertas'}</div>
              </div>
            </Link>
          ))}
        </CardContent>
      </Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <TrendCard d={d} />
        <LevelsCard d={d} />
      </div>

      <RankTable title="Por grupo" description="Ordenado por grado. Bajo = estudiantes con al menos una asignatura en desempeño Bajo." rows={d.by_group} dec={dec}
        name={(r) => r.name} sub={(r) => r.level} extra={{ head: 'Riesgo alto', cell: (r) => r.risk_red }} />
      <div className="grid gap-4">
        <RankTable title="Por asignatura" description="Ordenado por el porcentaje de notas en Bajo." rows={d.by_subject} dec={dec} name={(r) => r.name} mode="grades" />
        {d.by_teacher && <RankTable title="Por docente" description="Docente titular de cada asignatura." rows={d.by_teacher} dec={dec} name={(r) => r.name} sub={(r) => `${r.offerings} asignaturas`} mode="grades" />}
      </div>
      {d.critical.length > 0 && (
        <Card className="gap-3 py-5">
          <CardHeader className="px-5">
            <CardTitle className="text-base">Asignaturas con más estudiantes en Bajo</CardTitle>
            <CardDescription>Grupo y asignatura con el mayor porcentaje de estudiantes en desempeño Bajo en el corte.</CardDescription>
          </CardHeader>
          <CardContent className="px-5">
            <ul className="divide-y">
              {d.critical.map((c) => (
                <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                  <span><span className="font-medium">{c.subject}</span> · {c.group}<span className="text-muted-foreground"> · {c.teacher || 'Sin docente titular'}</span></span>
                  <span className="tabular-nums">{c.failing} de {c.students} en Bajo ({pct(c.failing_students_pct)}) · promedio {num(c.average, dec)}</span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  )
}

function Kpi({ label, value, detail }: { label: string; value: string; detail: string }) {
  return (
    <Card className="gap-1 py-4">
      <CardHeader className="px-4"><CardDescription>{label}</CardDescription></CardHeader>
      <CardContent className="px-4">
        <p className="text-2xl font-semibold tabular-nums">{value}</p>
        <p className="text-muted-foreground mt-0.5 text-xs">{detail}</p>
      </CardContent>
    </Card>
  )
}

function TrendCard({ d }: { d: Overview }) {
  const dec = d.scale.decimals
  const data = d.trend.map((t) => ({ ...t, short: t.name.replace(' periodo', ''), avg: t.average }))
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5">
        <CardTitle className="text-base">Promedio por corte</CardTitle>
        <CardDescription>La línea punteada es la nota mínima para aprobar ({num(d.scale.passing_score, dec)}).</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3 px-2 sm:px-5">
        <div className="h-48" role="img" aria-label={`Promedio por corte: ${d.trend.map((t) => `${t.name} ${num(t.average, dec)}`).join(', ')}`}>
          <ResponsiveContainer width="100%" height="100%">
            <LineChart data={data} margin={{ left: -16, right: 16, top: 12, bottom: 0 }}>
              <CartesianGrid stroke="var(--border)" vertical={false} />
              <XAxis dataKey="short" tick={axisTick} tickLine={false} axisLine={false} />
              <YAxis domain={[d.scale.min_score, d.scale.max_score]} tick={axisTick} tickLine={false} axisLine={false} tickFormatter={(v) => num(Number(v), 0)} />
              <ReferenceLine y={d.scale.passing_score} stroke="var(--muted-foreground)" strokeDasharray="4 4" />
              <Tooltip contentStyle={tooltipStyle} cursor={{ stroke: 'var(--muted-foreground)', strokeWidth: 1 }}
                labelFormatter={(_, p) => p?.[0]?.payload?.name ?? ''}
                formatter={(v, _n, p) => [`${num(Number(v), dec)} · ${pct(p?.payload?.failing_students_pct)} con alguna en Bajo`, 'Promedio']} />
              <Line isAnimationActive={false} type="monotone" dataKey="avg" stroke="var(--chart-1)" strokeWidth={2} connectNulls={false}
                dot={{ r: 4, fill: 'var(--chart-1)', stroke: 'var(--card)', strokeWidth: 2 }} activeDot={{ r: 6, stroke: 'var(--card)', strokeWidth: 2 }} />
            </LineChart>
          </ResponsiveContainer>
        </div>
        <Table>
          <TableHeader><TableRow><TableHead>Corte</TableHead><TableHead className="text-right">Promedio</TableHead><TableHead className="text-right">Con alguna en Bajo</TableHead></TableRow></TableHeader>
          <TableBody>
            {d.trend.map((t) => (
              <TableRow key={t.id}>
                <TableCell>{t.name}{t.status !== 'closed' && <span className="text-muted-foreground text-xs"> · abierto</span>}</TableCell>
                <TableCell className="text-right tabular-nums">{num(t.average, dec)}</TableCell>
                <TableCell className="text-right tabular-nums">{pct(t.failing_students_pct)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  )
}

function LevelsCard({ d }: { d: Overview }) {
  const total = d.levels.reduce((s, l) => s + l.count, 0)
  const data = d.levels.map((l, i) => ({ ...l, share: total ? (l.count * 100) / total : 0, fill: levelColor(i, d.levels.length) }))
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5">
        <CardTitle className="text-base">Desempeños del corte</CardTitle>
        <CardDescription>{total} notas de asignatura según la escala institucional.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3 px-2 sm:px-5">
        <div className="h-48" role="img" aria-label={`Desempeños: ${data.map((l) => `${l.name} ${l.count}`).join(', ')}`}>
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={data} margin={{ left: -16, right: 8, top: 20, bottom: 0 }} barCategoryGap="28%">
              <CartesianGrid stroke="var(--border)" vertical={false} />
              <XAxis dataKey="name" tick={axisTick} tickLine={false} axisLine={false} />
              <YAxis allowDecimals={false} tick={axisTick} tickLine={false} axisLine={false} />
              <Tooltip contentStyle={tooltipStyle} cursor={{ fill: 'var(--accent)' }} formatter={(v, _n, p) => [`${v} notas (${pct(p?.payload?.share)})`, p?.payload?.name]} labelFormatter={() => ''} />
              <Bar isAnimationActive={false} dataKey="count" radius={[4, 4, 0, 0]}>
                {data.map((l) => <Cell key={l.name} fill={l.fill} />)}
                <LabelList dataKey="share" position="top" formatter={(v) => pct(Number(v)).replace(' ', '\u00a0')} style={{ fontSize: 11, fill: 'var(--foreground)' }} />
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </div>
        <Table>
          <TableHeader><TableRow><TableHead>Desempeño</TableHead><TableHead className="text-right">Notas</TableHead><TableHead className="text-right">Porcentaje</TableHead></TableRow></TableHeader>
          <TableBody>
            {data.map((l) => (
              <TableRow key={l.name}>
                <TableCell><span className="mr-2 inline-block size-2.5 rounded-sm align-middle" style={{ background: l.fill }} aria-hidden />{l.name}</TableCell>
                <TableCell className="text-right tabular-nums">{l.count}</TableCell>
                <TableCell className="text-right tabular-nums">{pct(l.share)}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  )
}

function RankTable<T extends Stats & { id: number }>({ title, description, rows, dec, name, sub, extra, mode = 'students' }: {
  title: string
  description: string
  rows: T[]
  dec: number
  name: (r: T) => string
  sub?: (r: T) => string
  extra?: { head: string; cell: (r: T) => number }
  mode?: 'students' | 'grades'
}) {
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5">
        <CardTitle className="text-base">{title}</CardTitle>
        <CardDescription>{description}</CardDescription>
      </CardHeader>
      <CardContent className="px-5">
        <div className="overflow-x-auto">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{title.replace('Por ', '').replace(/^./, (c) => c.toUpperCase())}</TableHead>
                <TableHead className="text-right">Estudiantes</TableHead>
                <TableHead className="text-right">Promedio</TableHead>
                <TableHead className="w-64">{mode === 'grades' ? 'Notas en Bajo' : 'Estudiantes en Bajo'}</TableHead>
                {extra && <TableHead className="text-right">{extra.head}</TableHead>}
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((r) => {
                const value = mode === 'grades' ? r.failing_pct : r.failing_students_pct
                const count = mode === 'grades' ? r.failing : r.failing_students
                return (
                  <TableRow key={r.id}>
                    <TableCell><span className="font-medium">{name(r)}</span>{sub && <span className="text-muted-foreground text-xs"> · {sub(r)}</span>}</TableCell>
                    <TableCell className="text-right tabular-nums">{r.students}</TableCell>
                    <TableCell className="text-right tabular-nums">{num(r.average, dec)}</TableCell>
                    <TableCell>
                      <div className="flex items-center gap-2">
                        <Meter value={value} label={`${name(r)}: ${pct(value)} en Bajo`} />
                        <span className="w-28 shrink-0 text-right text-xs whitespace-nowrap tabular-nums">{count} · {pct(value)}</span>
                      </div>
                    </TableCell>
                    {extra && <TableCell className="text-right tabular-nums">{extra.cell(r)}</TableCell>}
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
        </div>
      </CardContent>
    </Card>
  )
}
