import { Area, AreaChart, Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { cn } from '@/lib/utils'
import type { DashboardWidget, DistributionWidget, KpiWidget, ListWidget, SeriesWidget } from '@/types/api'

const nf = new Intl.NumberFormat('es-CO')
const tooltipStyle = { background: 'var(--popover)', border: '1px solid var(--border)', borderRadius: 8, color: 'var(--popover-foreground)', fontSize: 12 }

function Kpi({ widget }: { widget: KpiWidget }) {
  return (
    <Card className="gap-2 py-5">
      <CardHeader className="px-5">
        <CardDescription>{widget.title}</CardDescription>
      </CardHeader>
      <CardContent className="px-5">
        <p className={cn('text-3xl font-semibold tabular-nums', widget.tone === 'danger' && 'text-destructive', widget.tone === 'warning' && 'text-warning')}>
          {nf.format(widget.value)}
        </p>
        {widget.description && <p className="text-muted-foreground mt-1 text-xs">{widget.description}</p>}
      </CardContent>
    </Card>
  )
}

function ListCard({ widget }: { widget: ListWidget }) {
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5">
        <CardTitle className="text-base">{widget.title}</CardTitle>
      </CardHeader>
      <CardContent className="px-5">
        <dl className="grid gap-2 text-sm">
          {widget.items.map((item) => (
            <div key={item.label} className="flex justify-between gap-4">
              <dt className="text-muted-foreground">{item.label}</dt>
              <dd className="text-right font-medium">{item.value}</dd>
            </div>
          ))}
        </dl>
      </CardContent>
    </Card>
  )
}

function SeriesCard({ widget }: { widget: SeriesWidget }) {
  const data = widget.data.map((d) => ({ ...d, short: d.label.slice(5) }))
  const total = widget.data.reduce((s, d) => s + d.value, 0)
  return (
    <Card className="gap-3 py-5 lg:col-span-2">
      <CardHeader className="px-5">
        <CardTitle className="text-base">{widget.title}</CardTitle>
        <CardDescription>{nf.format(total)} en el periodo</CardDescription>
      </CardHeader>
      <CardContent className="h-64 px-2 sm:px-5" role="img" aria-label={`${widget.title}: ${total} en total`}>
        <ResponsiveContainer width="100%" height="100%">
          <AreaChart data={data} margin={{ left: -20, right: 8, top: 8 }}>
            <CartesianGrid strokeDasharray="3 3" stroke="var(--border)" vertical={false} />
            <XAxis dataKey="short" tick={{ fontSize: 11, fill: 'var(--muted-foreground)' }} tickLine={false} axisLine={false} />
            <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: 'var(--muted-foreground)' }} tickLine={false} axisLine={false} />
            <Tooltip contentStyle={tooltipStyle} labelFormatter={(_, p) => p?.[0]?.payload?.label ?? ''} formatter={(v) => [nf.format(Number(v)), 'Operaciones']} />
            <Area isAnimationActive={false} type="monotone" dataKey="value" stroke="var(--chart-1)" fill="var(--chart-1)" fillOpacity={0.15} strokeWidth={2} />
          </AreaChart>
        </ResponsiveContainer>
      </CardContent>
    </Card>
  )
}

function DistributionCard({ widget }: { widget: DistributionWidget }) {
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5">
        <CardTitle className="text-base">{widget.title}</CardTitle>
      </CardHeader>
      <CardContent className="px-2 sm:px-5" style={{ height: Math.max(256, widget.data.length * 30 + 32) }}>
        <ResponsiveContainer width="100%" height="100%">
          <BarChart data={widget.data} layout="vertical" margin={{ left: 8, right: 16 }}>
            <XAxis type="number" allowDecimals={false} hide />
            <YAxis type="category" dataKey="label" width={130} tick={{ fontSize: 11, fill: 'var(--muted-foreground)' }} tickLine={false} axisLine={false} />
            <Tooltip contentStyle={tooltipStyle} cursor={{ fill: 'var(--accent)' }} formatter={(v) => [nf.format(Number(v)), 'Valor']} />
            <Bar isAnimationActive={false} dataKey="value" fill="var(--chart-2)" radius={[0, 4, 4, 0]} barSize={14} />
          </BarChart>
        </ResponsiveContainer>
      </CardContent>
    </Card>
  )
}

/** Renderiza cualquier widget según su tipo; nuevos módulos solo agregan proveedores en el backend. */
export function WidgetRenderer({ widget }: { widget: DashboardWidget }) {
  switch (widget.type) {
    case 'kpi':
      return <Kpi widget={widget} />
    case 'list':
      return <ListCard widget={widget} />
    case 'series':
      return <SeriesCard widget={widget} />
    case 'distribution':
      return <DistributionCard widget={widget} />
  }
}
