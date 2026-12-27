import { Link } from 'react-router'

const CLS = 'shrink-0 rounded border border-violet-300 bg-violet-50 px-1 text-[10px] leading-4 font-semibold tracking-wide text-violet-800 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-200'

/** Marca «PIAR»: el estudiante tiene ajustes razonables aprobados. Con studentId, enlaza a su PIAR. */
export function PiarMark({ studentId }: { studentId?: number }) {
  const title = 'Tiene PIAR aprobado: aplique los ajustes razonables de su asignatura'
  if (studentId) {
    return <Link to={`/inclusion/${studentId}`} className={CLS} title={title} aria-label={`PIAR: ver los ajustes`} onClick={(e) => e.stopPropagation()}>PIAR</Link>
  }
  return <span className={CLS} title={title}>PIAR</span>
}
