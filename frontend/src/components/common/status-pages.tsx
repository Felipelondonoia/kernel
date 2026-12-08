import { Link } from 'react-router'
import { ShieldX, SearchX } from 'lucide-react'
import { Button } from '@/components/ui/button'

function StatusPage({ icon: Icon, code, title, text }: { icon: typeof ShieldX; code: string; title: string; text: string }) {
  return (
    <div className="flex min-h-[60vh] flex-col items-center justify-center gap-3 p-6 text-center">
      <Icon className="text-muted-foreground size-12" aria-hidden />
      <p className="text-muted-foreground text-sm font-medium">{code}</p>
      <h1 className="text-2xl font-semibold">{title}</h1>
      <p className="text-muted-foreground max-w-md">{text}</p>
      <Button asChild className="mt-2">
        <Link to="/dashboard">Volver al inicio</Link>
      </Button>
    </div>
  )
}

export const ForbiddenPage = () => (
  <StatusPage icon={ShieldX} code="403" title="Acceso no autorizado" text="Su rol no tiene permiso para consultar esta sección. Si cree que es un error, contacte a la administración." />
)
export const NotFoundPage = () => (
  <StatusPage icon={SearchX} code="404" title="Página no encontrada" text="La dirección no existe o fue movida." />
)
