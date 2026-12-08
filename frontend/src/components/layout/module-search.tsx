import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router'
import { Search } from 'lucide-react'
import { Input } from '@/components/ui/input'
import { useVisibleNav } from '@/app/use-visible-nav'

/**
 * Buscador de la barra superior: navega entre los módulos autorizados.
 * En fases siguientes se amplía con búsqueda de estudiantes y docentes vía API.
 */
export function ModuleSearch() {
  const items = useVisibleNav()
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [open, setOpen] = useState(false)

  const results = useMemo(() => {
    const q = query.trim().toLowerCase()
    return q ? items.filter((i) => i.label.toLowerCase().includes(q)) : []
  }, [items, query])

  const go = (path: string) => {
    navigate(path)
    setQuery('')
    setOpen(false)
  }

  return (
    <div className="relative w-full max-w-sm">
      <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" aria-hidden />
      <Input
        type="search"
        role="combobox"
        aria-expanded={open && results.length > 0}
        aria-controls="module-search-results"
        aria-label="Buscar módulo"
        placeholder="Buscar módulo…"
        className="pl-8"
        value={query}
        onChange={(e) => {
          setQuery(e.target.value)
          setOpen(true)
        }}
        onBlur={() => setTimeout(() => setOpen(false), 150)}
        onKeyDown={(e) => {
          if (e.key === 'Enter' && results[0]) go(results[0].path)
          if (e.key === 'Escape') setOpen(false)
        }}
      />
      {open && query && (
        <ul id="module-search-results" role="listbox" className="bg-popover absolute z-40 mt-1 w-full rounded-md border p-1 shadow-md">
          {results.length === 0 ? (
            <li className="text-muted-foreground px-2 py-1.5 text-sm">Sin resultados</li>
          ) : (
            results.map((r) => (
              <li key={r.path} role="option" aria-selected={false}>
                <button type="button" className="hover:bg-accent flex w-full items-center gap-2 rounded-sm px-2 py-1.5 text-sm" onMouseDown={() => go(r.path)}>
                  <r.icon className="size-4" aria-hidden /> {r.label}
                </button>
              </li>
            ))
          )}
        </ul>
      )}
    </div>
  )
}
