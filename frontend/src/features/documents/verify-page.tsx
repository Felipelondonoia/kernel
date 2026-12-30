import { useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { BadgeCheck, Ban, Loader2, SearchX } from 'lucide-react'
import { BrandLogo } from '@/components/common/brand'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { formatDateTime } from '@/lib/utils'
import { useVerification } from './api'

/** Página pública: verifica un documento por su código (QR). No requiere sesión. */
export function VerifyPage() {
  const { code = '' } = useParams()
  const navigate = useNavigate()
  const [input, setInput] = useState(code)
  const clean = code.replace(/[^A-Za-z0-9]/g, '')
  const query = useVerification(code)
  const v = query.data

  return (
    <div className="bg-background flex min-h-svh items-start justify-center p-4 sm:items-center">
      <div className="w-full max-w-lg space-y-4">
        <div className="flex flex-wrap items-center gap-3"><BrandLogo className="w-[170px]" /><span className="text-muted-foreground border-l pl-3 text-sm">Verificación de documentos</span></div>
        <Card>
          <CardHeader>
            <CardTitle>Verificar un documento</CardTitle>
            <CardDescription>Escriba el código de verificación impreso junto al código QR.</CardDescription>
          </CardHeader>
          <CardContent>
            <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); navigate(`/verificar/${input.trim().toUpperCase()}`) }}>
              <Input aria-label="Código de verificación" placeholder="XXXX-XXXX-XXXX" className="font-mono uppercase" value={input} onChange={(e) => setInput(e.target.value)} />
              <Button type="submit">Verificar</Button>
            </form>
          </CardContent>
        </Card>
        {clean.length > 0 && clean.length !== 12 && <p role="alert" className="text-destructive text-sm">El código tiene 12 caracteres (letras y números).</p>}
        {query.isFetching && <p className="text-muted-foreground flex items-center gap-2 text-sm"><Loader2 className="size-4 animate-spin" /> Verificando…</p>}
        {query.isError && <p role="alert" className="text-destructive text-sm">No fue posible verificar en este momento. Intente de nuevo.</p>}
        {query.isSuccess && v === null && (
          <Card role="status" className="border-destructive/50">
            <CardContent className="flex items-start gap-3">
              <SearchX className="text-destructive mt-0.5 size-6 shrink-0" />
              <div><p className="font-medium">No existe un documento con ese código.</p><p className="text-muted-foreground text-sm">Revise el código. Si el documento fue alterado, no será válido.</p></div>
            </CardContent>
          </Card>
        )}
        {v && (
          <Card role="status" className={v.valid ? 'border-success/60' : 'border-destructive/60'}>
            <CardHeader>
              <CardTitle className={v.valid ? 'text-success flex items-center gap-2' : 'text-destructive flex items-center gap-2'}>
                {v.valid ? <BadgeCheck /> : <Ban />} {v.valid ? 'Documento auténtico y vigente' : 'Documento anulado'}
              </CardTitle>
              {!v.valid && <CardDescription>{v.revoke_reason}{v.revoked_at && ` · ${formatDateTime(v.revoked_at)}`}</CardDescription>}
            </CardHeader>
            <CardContent>
              <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                <dt className="text-muted-foreground">Documento</dt><dd>{v.title}</dd>
                <dt className="text-muted-foreground">Número</dt><dd className="font-medium">{v.number}</dd>
                <dt className="text-muted-foreground">Institución</dt><dd>{v.institution}{v.city ? ` (${v.city})` : ''}</dd>
                <dt className="text-muted-foreground">Estudiante</dt><dd>{v.student}</dd>
                <dt className="text-muted-foreground">Identificación</dt><dd>{v.document}</dd>
                <dt className="text-muted-foreground">Emitido</dt><dd>{formatDateTime(v.issued_at)}</dd>
              </dl>
              <p className="text-muted-foreground mt-4 text-xs">Compare estos datos con el documento impreso. Esta página no muestra las notas ni otros datos personales.</p>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  )
}
