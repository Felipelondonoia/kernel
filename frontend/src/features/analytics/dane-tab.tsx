import { useState } from 'react'
import { FileSpreadsheet, Info, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { ErrorState } from '@/components/common/states'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { errorText } from '@/lib/api-errors'
import { formatDate } from '@/features/evaluation/logic'
import { downloadDane, useDane } from './api'

/** Reporte estadístico: insumo para el formulario C-600 del DANE (matrícula y resultados por grado). */
export function DaneTab({ academicPeriodId }: { academicPeriodId?: number }) {
  const query = useDane(academicPeriodId)
  const [busy, setBusy] = useState(false)
  if (query.isError) return <ErrorState error={query.error} onRetry={() => query.refetch()} />
  if (!query.data) return <Skeleton className="h-96 w-full" />
  const d = query.data

  const download = async () => {
    setBusy(true)
    try {
      await downloadDane(academicPeriodId, `dane-${d.academic_period.name.toLowerCase().replace(/\s+/g, '-')}.xlsx`)
    } catch (e) {
      toast.error(errorText(e, 'No fue posible generar el archivo.'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <p className="text-muted-foreground flex max-w-2xl items-start gap-2 text-sm">
          <Info className="mt-0.5 size-4 shrink-0" aria-hidden />
          Insumo para diligenciar el formulario C-600 del DANE. No reemplaza el formulario oficial. La edad es la cumplida al {formatDate(d.reference_date)}, inicio del año lectivo.
        </p>
        <Button variant="outline" size="sm" onClick={download} disabled={busy}>{busy ? <Loader2 className="animate-spin" /> : <FileSpreadsheet />} Descargar Excel</Button>
      </div>

      <Section title="Matrícula por grado y sexo" description={`${d.by_sex.total.total} estudiantes matriculados hoy en ${d.academic_period.name}.`}>
        <Table>
          <TableHeader><TableRow><TableHead>Grado</TableHead><TableHead className="text-right">Mujeres</TableHead><TableHead className="text-right">Hombres</TableHead><TableHead className="text-right">Sin dato</TableHead><TableHead className="text-right">Total</TableHead></TableRow></TableHeader>
          <TableBody>
            {d.by_sex.rows.map((r) => (
              <TableRow key={r.level}><TableCell>{r.level}</TableCell><N v={r.female} /><N v={r.male} /><N v={r.unknown} /><N v={r.total} strong /></TableRow>
            ))}
            <TableRow className="bg-muted/50 font-medium"><TableCell>Total</TableCell><N v={d.by_sex.total.female} /><N v={d.by_sex.total.male} /><N v={d.by_sex.total.unknown} /><N v={d.by_sex.total.total} strong /></TableRow>
          </TableBody>
        </Table>
      </Section>

      <Section title="Matrícula por grado y edad" description="Años cumplidos al inicio del año lectivo.">
        <div className="overflow-x-auto">
          <Table>
            <TableHeader><TableRow><TableHead>Grado</TableHead>{d.by_age.ages.map((a) => <TableHead key={a} className="text-right">{a} años</TableHead>)}<TableHead className="text-right">Sin dato</TableHead><TableHead className="text-right">Total</TableHead></TableRow></TableHeader>
            <TableBody>
              {d.by_age.rows.map((r) => (
                <TableRow key={r.level}><TableCell>{r.level}</TableCell>{d.by_age.ages.map((a) => <N key={a} v={r.ages[a] ?? 0} dim />)}<N v={r.unknown} dim /><N v={r.total} strong /></TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </Section>

      <Section title="Resultados del año" description={d.year_complete ? 'Todos los cortes están cerrados.' : `Proyección con las notas actuales: hay cortes abiertos. No aprueba quien pierde ${d.rule.fail_year_subjects} o más asignaturas.`}>
        <Table>
          <TableHeader><TableRow><TableHead>Grado</TableHead><TableHead className="text-right">Matriculados</TableHead><TableHead className="text-right">Aprobados</TableHead><TableHead className="text-right">Pendientes de nivelación</TableHead><TableHead className="text-right">No aprobados</TableHead><TableHead className="text-right">Retirados</TableHead></TableRow></TableHeader>
          <TableBody>
            {d.results.rows.map((r) => (
              <TableRow key={r.level}><TableCell>{r.level}</TableCell><N v={r.enrolled} strong /><N v={r.promoted} /><N v={r.pending} /><N v={r.not_promoted} /><N v={r.withdrawn} /></TableRow>
            ))}
            <TableRow className="bg-muted/50 font-medium"><TableCell>Total</TableCell><N v={d.results.total.enrolled} strong /><N v={d.results.total.promoted} /><N v={d.results.total.pending} /><N v={d.results.total.not_promoted} /><N v={d.results.total.withdrawn} /></TableRow>
          </TableBody>
        </Table>
      </Section>
    </div>
  )
}

function Section({ title, description, children }: { title: string; description: string; children: React.ReactNode }) {
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5"><CardTitle className="text-base">{title}</CardTitle><CardDescription>{description}</CardDescription></CardHeader>
      <CardContent className="px-5">{children}</CardContent>
    </Card>
  )
}

function N({ v, strong, dim }: { v: number; strong?: boolean; dim?: boolean }) {
  return <TableCell className={`text-right tabular-nums ${strong ? 'font-medium' : ''} ${dim && v === 0 ? 'text-muted-foreground' : ''}`}>{v}</TableCell>
}
