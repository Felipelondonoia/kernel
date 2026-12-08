import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'

type Labels = Record<string, string>
const Ctx = createContext<{ labels: Labels; set: (path: string, label: string | null) => void }>({ labels: {}, set: () => {} })

/** Permite que una página de detalle reemplace "#id" en las migas de pan por un nombre legible. */
export function BreadcrumbProvider({ children }: { children: ReactNode }) {
  const [labels, setLabels] = useState<Labels>({})
  const set = useCallback((path: string, label: string | null) => {
    setLabels((cur) => {
      if (label === null) {
        if (!(path in cur)) return cur
        const next = { ...cur }
        delete next[path]
        return next
      }
      return cur[path] === label ? cur : { ...cur, [path]: label }
    })
  }, [])
  const value = useMemo(() => ({ labels, set }), [labels, set])
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useBreadcrumbLabels(): Labels {
  return useContext(Ctx).labels
}

/** Registra la etiqueta del segmento actual (p. ej. "/grupos/7" → "602"). */
// eslint-disable-next-line react-refresh/only-export-components
export function useBreadcrumbLabel(path: string, label: string | undefined) {
  const { set } = useContext(Ctx)
  useEffect(() => {
    if (!label) return
    set(path, label)
    return () => set(path, null)
  }, [path, label, set])
}
