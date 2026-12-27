import { useState } from 'react'
import { Loader2, Sparkles, Wand2 } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { errorText } from '@/lib/api-errors'
import { useAnalyze, useGeneratePiar } from './api'
import type { Category } from './types'
import { useDebounce } from '@/hooks/use-debounce'

/**
 * Lo único que escribe el docente: el diagnóstico. Con él la plataforma reconoce la categoría y genera
 * los anexos 1, 2 y 3 del PIAR. Si no la reconoce, el docente elige la categoría (no llena formatos).
 */
export function DiagnosisForm({ studentId, categories, initial, onDone }: {
  studentId: number
  categories: Category[]
  initial?: { diagnosis: string | null; diagnosis_source: string | null; diagnosis_date: string | null; has_medical_support: boolean }
  onDone?: () => void
}) {
  const [diagnosis, setDiagnosis] = useState(initial?.diagnosis ?? '')
  const [source, setSource] = useState(initial?.diagnosis_source ?? '')
  const [date, setDate] = useState(initial?.diagnosis_date ?? '')
  const [support, setSupport] = useState(initial?.has_medical_support ?? false)
  const [manual, setManual] = useState<string[]>([])
  const [error, setError] = useState<string | null>(null)
  const debounced = useDebounce(diagnosis, 400)
  const analysis = useAnalyze(debounced)
  const generate = useGeneratePiar(studentId)
  const detected = debounced.trim().length >= 4 ? (analysis.data?.detected ?? []) : []
  const needsManual = debounced.trim().length >= 4 && analysis.isSuccess && detected.length === 0

  const submit = async () => {
    setError(null)
    try {
      await generate.mutateAsync({ diagnosis, diagnosis_source: source || undefined, diagnosis_date: date || undefined, has_medical_support: support, categories: needsManual ? manual : undefined })
      toast.success('PIAR generado. Quedó en revisión de orientación.')
      onDone?.()
    } catch (e) {
      setError(errorText(e))
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="flex items-center gap-2 text-base"><Wand2 className="size-4" /> Diagnóstico del estudiante</CardTitle>
        <CardDescription>Escriba el diagnóstico tal como aparece en el soporte médico o pedagógico (nombre o código CIE-10). La plataforma genera los formatos del PIAR; no tiene que diligenciarlos.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="space-y-1.5">
          <Label htmlFor="piar-diagnosis">Diagnóstico</Label>
          <Textarea id="piar-diagnosis" rows={3} maxLength={2000} value={diagnosis} onChange={(e) => setDiagnosis(e.target.value)} placeholder="Ej.: Trastorno del espectro autista (F84.0), con sensibilidad al ruido." />
          <div className="flex min-h-6 flex-wrap items-center gap-1.5 text-sm" aria-live="polite">
            {analysis.isFetching && <Loader2 className="text-muted-foreground size-3.5 animate-spin" />}
            {detected.length > 0 && (
              <>
                <span className="text-muted-foreground">La plataforma reconoce:</span>
                {detected.map((d) => <Badge key={d.key} variant="secondary"><Sparkles /> {d.label}</Badge>)}
                {detected.some((d) => !d.disability) && <span className="text-muted-foreground text-xs">(no es categoría de discapacidad del Decreto 1421, pero sí recibe ajustes)</span>}
              </>
            )}
          </div>
        </div>
        {needsManual && (
          <fieldset className="space-y-2 rounded-lg border p-3">
            <legend className="px-1 text-sm font-medium">No se reconoce el diagnóstico. Elija la categoría que corresponde:</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {categories.map((c) => (
                <label key={c.key} className="flex items-center gap-2 text-sm">
                  <Checkbox checked={manual.includes(c.key)} onCheckedChange={(v) => setManual((m) => (v ? [...m, c.key] : m.filter((k) => k !== c.key)))} />
                  {c.label}
                </label>
              ))}
            </div>
          </fieldset>
        )}
        <div className="grid gap-3 sm:grid-cols-[1fr_11rem]">
          <div className="space-y-1.5">
            <Label htmlFor="piar-source">Quién emite el diagnóstico <span className="text-muted-foreground font-normal">(opcional)</span></Label>
            <Input id="piar-source" maxLength={200} value={source} onChange={(e) => setSource(e.target.value)} placeholder="Ej.: Neuropediatría, IPS…" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="piar-date">Fecha <span className="text-muted-foreground font-normal">(opcional)</span></Label>
            <Input id="piar-date" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
          </div>
        </div>
        <label className="flex items-center gap-2 text-sm">
          <Checkbox checked={support} onCheckedChange={(v) => setSupport(v === true)} /> Tiene soporte médico o terapéutico del diagnóstico
        </label>
        {error && <p className="text-destructive text-sm" role="alert">{error}</p>}
        <div className="flex justify-end">
          <Button onClick={submit} disabled={generate.isPending || diagnosis.trim().length < 4 || (needsManual && manual.length === 0)}>
            {generate.isPending ? <Loader2 className="animate-spin" /> : <Wand2 />} {initial ? 'Regenerar el PIAR' : 'Generar el PIAR'}
          </Button>
        </div>
      </CardContent>
    </Card>
  )
}
