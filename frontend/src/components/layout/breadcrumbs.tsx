import { Link, useLocation } from 'react-router'
import { ChevronRight } from 'lucide-react'
import { BREADCRUMB_LABELS } from '@/app/navigation'
import { useBreadcrumbLabels } from './breadcrumb-context'

export function Breadcrumbs() {
  const { pathname } = useLocation()
  const parts = pathname.split('/').filter(Boolean)
  const dynamic = useBreadcrumbLabels()

  return (
    <nav aria-label="Migas de pan" className="text-muted-foreground flex items-center gap-1 text-sm">
      <Link to="/dashboard" className="hover:text-foreground">
        Inicio
      </Link>
      {parts.map((part, i) => {
        const to = '/' + parts.slice(0, i + 1).join('/')
        const label = dynamic[to] ?? BREADCRUMB_LABELS[part] ?? (/^\d+$/.test(part) ? `#${part}` : part)
        const last = i === parts.length - 1
        return (
          <span key={to} className="flex items-center gap-1">
            <ChevronRight className="size-3.5" aria-hidden />
            {last ? (
              <span aria-current="page" className="text-foreground font-medium">
                {label}
              </span>
            ) : (
              <Link to={to} className="hover:text-foreground">
                {label}
              </Link>
            )}
          </span>
        )
      })}
    </nav>
  )
}
