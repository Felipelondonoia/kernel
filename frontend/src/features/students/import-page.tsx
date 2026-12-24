import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { CheckCircle2, Download, FileUp, Loader2, TriangleAlert } from 'lucide-react'
import { toast } from 'sonner'
import { PageHeader } from '@/components/common/page-header'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useImportStudents } from './api'
import { buildTemplate } from './import-template'
import type { ImportResult } from './types'

function downloadTemplate() {
  const url = URL.createObjectURL(new Blob([buildTemplate()], { type: 'text/csv;charset=utf-8' }))
  const a = document.createElement('a')
  a.href = url
  a.download = 'plantilla_estudiantes.csv'
  a.click()
  URL.revokeObjectURL(url)
}

export function ImportStudentsPage() {
  const input = useRef<HTMLInputElement>(null)
  const [file, setFile] = useState<File | null>(null)
  const [result, setResult] = useState<ImportResult | null>(null)
  const importer = useImportStudents()

  async function run(dryRun: boolean) {
    if (!file) return
    try {
      const r = await importer.mutateAsync({ file, dryRun })
      setResult(r)
      if (!dryRun && r.created) toast.success(`${r.created} estudiantes importados`)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'No fue posible procesar el archivo.')
    }
  }

  const done = result && !result.dry_run && result.created > 0

  return (
    <div className="space-y-6">
      <PageHeader
        title="Importar estudiantes"
        description="Cargue un archivo CSV. Primero se valida todo el archivo; si hay un solo error no se crea ningún estudiante."
        actions={<Button variant="outline" onClick={downloadTemplate}><Download /> Descargar plantilla</Button>}
      />

      <Card>
        <CardHeader>
          <CardTitle>1. Prepare el archivo</CardTitle>
          <CardDescription>
            Use la plantilla. Obligatorias: tipo_documento (TI, RC, CC, CE, PA, PPT), numero_documento, primer_nombre y primer_apellido.
            La fecha puede ir como DD/MM/AAAA o AAAA-MM-DD. Si escribe el grupo (p. ej. 601), el estudiante queda matriculado en el periodo vigente.
            Si dos hermanos tienen el mismo documento de acudiente, se vincula la misma persona. Máximo 2.000 filas.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-center">
          <input
            ref={input}
            type="file"
            accept=".csv,text/csv"
            className="hidden"
            aria-label="Archivo CSV"
            onChange={(e) => {
              setFile(e.target.files?.[0] ?? null)
              setResult(null)
            }}
          />
          <Button variant="outline" onClick={() => input.current?.click()}><FileUp /> {file ? 'Cambiar archivo' : 'Seleccionar archivo'}</Button>
          <span className="text-muted-foreground text-sm">{file ? `${file.name} · ${(file.size / 1024).toFixed(1)} KB` : 'Ningún archivo seleccionado'}</span>
          <div className="flex gap-2 sm:ml-auto">
            <Button variant="outline" disabled={!file || importer.isPending} onClick={() => run(true)}>
              {importer.isPending && importer.variables?.dryRun && <Loader2 className="animate-spin" />} 2. Validar
            </Button>
            <Button disabled={!file || importer.isPending || !result || !result.dry_run || result.errors.length > 0 || result.valid === 0} onClick={() => run(false)}>
              {importer.isPending && !importer.variables?.dryRun && <Loader2 className="animate-spin" />} 3. Importar {result?.dry_run && !result.errors.length ? `${result.valid} estudiantes` : ''}
            </Button>
          </div>
        </CardContent>
      </Card>

      {result && (
        <Card className="gap-0 py-0">
          <CardHeader className="py-4">
            {done ? (
              <CardTitle className="text-success flex items-center gap-2"><CheckCircle2 className="size-5" /> Se importaron {result.created} estudiantes ({result.academic_period})</CardTitle>
            ) : result.errors.length ? (
              <CardTitle className="text-destructive flex items-center gap-2"><TriangleAlert className="size-5" /> {result.errors.length} errores en {result.total} filas: corrija el archivo y vuelva a validar</CardTitle>
            ) : (
              <CardTitle className="flex items-center gap-2"><CheckCircle2 className="text-success size-5" /> {result.valid} de {result.total} filas válidas. Revise la vista previa e importe.</CardTitle>
            )}
            {done && <CardDescription><Link className="underline" to="/estudiantes">Ver el listado de estudiantes</Link></CardDescription>}
          </CardHeader>
          {result.errors.length > 0 ? (
            <Table>
              <TableHeader><TableRow><TableHead className="w-20">Fila</TableHead><TableHead className="w-48">Columna</TableHead><TableHead>Problema</TableHead></TableRow></TableHeader>
              <TableBody>
                {result.errors.slice(0, 200).map((e, i) => (
                  <TableRow key={i}><TableCell className="tabular-nums">{e.row}</TableCell><TableCell className="font-mono text-xs">{e.column}</TableCell><TableCell>{e.message}</TableCell></TableRow>
                ))}
              </TableBody>
            </Table>
          ) : !done && result.preview.length > 0 && (
            <Table>
              <TableHeader><TableRow><TableHead>Documento</TableHead><TableHead>Estudiante</TableHead><TableHead>Grupo</TableHead><TableHead>Acudiente</TableHead></TableRow></TableHeader>
              <TableBody>
                {result.preview.map((r, i) => (
                  <TableRow key={i}><TableCell className="tabular-nums">{r.document}</TableCell><TableCell>{r.name}</TableCell><TableCell>{r.group ?? '—'}</TableCell><TableCell>{r.guardian ?? '—'}</TableCell></TableRow>
                ))}
              </TableBody>
            </Table>
          )}
          {result.errors.length > 200 && <p className="text-muted-foreground border-t px-4 py-2 text-xs">Se muestran los primeros 200 errores.</p>}
          {!done && !result.errors.length && result.total > result.preview.length && <p className="text-muted-foreground border-t px-4 py-2 text-xs">Vista previa de las primeras {result.preview.length} filas.</p>}
        </Card>
      )}
    </div>
  )
}
