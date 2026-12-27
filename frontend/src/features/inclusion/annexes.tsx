import type { ReactNode } from 'react'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatDate } from '@/features/evaluation/logic'
import { formatScore } from '@/features/grades/grade-logic'
import type { PiarContent, PiarFollowup } from './types'

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <Card className="gap-3 py-5">
      <CardHeader className="px-5"><CardTitle className="text-base">{title}</CardTitle></CardHeader>
      <CardContent className="px-5 text-sm">{children}</CardContent>
    </Card>
  )
}

function Fields({ rows }: { rows: [string, ReactNode][] }) {
  return (
    <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
      {rows.map(([k, v]) => (
        <div key={k}>
          <dt className="text-muted-foreground text-xs">{k}</dt>
          <dd>{v || '—'}</dd>
        </div>
      ))}
    </dl>
  )
}

function List({ items }: { items: string[] }) {
  return <ul className="list-disc space-y-1 pl-5">{items.map((x) => <li key={x}>{x}</li>)}</ul>
}

export function Annex1({ c }: { c: PiarContent }) {
  const { student: s, guardians, health: h, education: e } = c.annex1
  return (
    <div className="space-y-4">
      <Section title="Información del estudiante">
        <Fields rows={[
          ['Nombre', s.name], ['Documento', s.document],
          ['Fecha de nacimiento', s.birth_date ? `${formatDate(s.birth_date)}${s.age !== null ? ` (${s.age} años)` : ''}` : null], ['Sexo', s.sex],
          ['Grado y grupo', `${s.grade} · ${s.group}`], ['Sede y jornada', [s.campus, s.shift].filter(Boolean).join(' · ')],
          ['Director de grupo', s.homeroom_teacher], ['Colegio anterior', s.previous_school],
        ]} />
      </Section>
      <Section title="Entorno familiar">
        {guardians.length === 0 ? <p className="text-muted-foreground">Sin acudientes registrados.</p> : (
          <ul className="space-y-1">
            {guardians.map((g) => <li key={g.name}><span className="font-medium">{g.name}</span> · {g.relationship}{g.primary && ' (principal)'}{g.phone && ` · ${g.phone}`}{g.lives_with ? ' · vive con el estudiante' : ''}</li>)}
          </ul>
        )}
      </Section>
      <Section title="Entorno de salud">
        <Fields rows={[
          ['Diagnóstico', h.diagnosis ?? <span className="text-muted-foreground">Reservado: lo consultan orientación, coordinación, quien lo registró y la familia.</span>],
          ['Categoría', <span key="cat" className="flex flex-wrap gap-1">{h.categories.map((x) => <Badge key={x.key} variant="outline">{x.label}{!x.disability && ' · no es discapacidad (D. 1421)'}</Badge>)}{h.multiple && <Badge variant="outline">Discapacidad múltiple</Badge>}</span>],
          ['Soporte del diagnóstico', `${h.has_medical_support ? 'Sí' : 'No'}${h.source ? ` · ${h.source}` : ''}${h.date ? ` · ${formatDate(h.date)}` : ''}`],
          ['EPS', h.insurer],
        ]} />
      </Section>
      <Section title="Entorno educativo">
        <Fields rows={[
          ['Trayectoria en la institución', e.history.map((x) => `${x.year}: ${x.group ?? 'sin grupo'} (${x.status})`).join('; ')],
          ['Asistencia en el año', e.attendance_pct !== null ? `${formatScore(e.attendance_pct, 1)} %` : 'Sin registros'],
          ['Reporta', c.annex1.reported_by],
        ]} />
      </Section>
    </div>
  )
}

export function Annex2({ c }: { c: PiarContent }) {
  const a = c.annex2
  return (
    <div className="space-y-4">
      <Section title="Características del estudiante">
        <div className="space-y-2">{a.characterization.map((x) => <p key={x.label}><span className="font-medium">{x.label}.</span> {x.text}</p>)}</div>
      </Section>
      <div className="grid gap-4 lg:grid-cols-2">
        <Section title="Barreras identificadas"><List items={a.barriers} /></Section>
        <Section title="Apoyos y recursos"><List items={a.supports} /></Section>
        <Section title="Ajustes curriculares">{a.curricular_flexibility && <Badge variant="secondary" className="mb-2">Con flexibilización curricular</Badge>}<List items={a.curricular} /></Section>
        <Section title="Ajustes didácticos y metodológicos"><List items={a.didactic} /></Section>
        <Section title="Ajustes evaluativos"><List items={a.evaluative} /></Section>
        <Section title="Ajustes que aplica la plataforma"><List items={a.platform} /></Section>
      </div>
      <Card className="gap-0 py-0">
        <CardHeader className="px-5 py-4"><CardTitle className="text-base">Objetivos y ajustes por asignatura</CardTitle></CardHeader>
        <Table>
          <TableHeader>
            <TableRow><TableHead className="w-44">Asignatura</TableHead><TableHead>Objetivos de aprendizaje</TableHead><TableHead>Ajustes propios del área</TableHead></TableRow>
          </TableHeader>
          <TableBody>
            {a.subjects.map((s) => (
              <TableRow key={s.offering_id} className="align-top">
                <TableCell className="whitespace-normal"><div className="font-medium">{s.subject}</div><div className="text-muted-foreground text-xs">{s.teacher ?? 'Sin docente'}</div></TableCell>
                <TableCell className="min-w-64 whitespace-normal">{s.objectives}<div className="text-muted-foreground mt-1 text-xs">{s.plan_source}</div></TableCell>
                <TableCell className="min-w-56 whitespace-normal">{s.area_adjustments.length ? <List items={s.area_adjustments} /> : <span className="text-muted-foreground">Los ajustes generales de este plan.</span>}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </Card>
      <Section title="Actividades en casa"><List items={a.home} /><p className="text-muted-foreground mt-3 text-xs">{a.review}</p></Section>
    </div>
  )
}

export function Annex3({ c, reviewer, reviewedAt, familyAck }: { c: PiarContent; reviewer: string | null; reviewedAt: string | null; familyAck: { by: string | null; at: string } | null }) {
  const a = c.annex3
  return (
    <div className="space-y-4">
      <Section title="Acta de acuerdo">
        <p>En {c.institution}, la familia, el estudiante y la institución acuerdan los ajustes razonables de este PIAR para el {c.academic_period.toLowerCase()} y asumen estos compromisos.</p>
      </Section>
      <div className="grid gap-4 lg:grid-cols-3">
        <Section title="La institución"><List items={a.commitments.institution} /></Section>
        <Section title="La familia"><List items={a.commitments.family} /></Section>
        <Section title="El estudiante"><List items={a.commitments.student} /></Section>
      </div>
      <Section title="Participantes y confirmación">
        <Fields rows={[
          ...a.participants.map((p) => [p.role, p.name] as [string, ReactNode]),
          ['Aprobó', reviewer ? `${reviewer}${reviewedAt ? ` · ${formatDate(reviewedAt)}` : ''}` : 'Pendiente'],
          ['Confirmación de la familia', familyAck ? `${familyAck.by} · ${formatDate(familyAck.at, true)}` : 'Pendiente'],
        ]} />
      </Section>
    </div>
  )
}

export function FollowupView({ f }: { f: PiarFollowup | null }) {
  if (!f) return <Section title="Seguimiento por periodo"><p className="text-muted-foreground">Sin notas para hacer el seguimiento.</p></Section>
  return (
    <Card className="gap-0 py-0">
      <CardHeader className="px-5 py-4">
        <CardTitle className="text-base">Seguimiento por periodo</CardTitle>
        <p className="text-muted-foreground text-sm">Se calcula solo con las notas de cada asignatura: si el estudiante aprueba, avanza con los ajustes; si no, hay que revisarlos.{f.published_only && ' Se muestran los cortes cerrados.'}</p>
      </CardHeader>
      <Table>
        <TableHeader>
          <TableRow><TableHead>Asignatura</TableHead>{f.assessment_periods.map((p) => <TableHead key={p.id}>{p.name}</TableHead>)}</TableRow>
        </TableHeader>
        <TableBody>
          {f.subjects.map((s) => (
            <TableRow key={s.subject} className="align-top">
              <TableCell className="font-medium">{s.subject}</TableCell>
              {s.periods.map((p) => (
                <TableCell key={p.assessment_period_id}>
                  {p.score === null ? <span className="text-muted-foreground">—</span> : (
                    <div>
                      <span className="tabular-nums">{formatScore(p.score, 1)}</span> <span className="text-muted-foreground text-xs">{p.level}</span>
                      <div className={p.valuation === 'Revisar los ajustes' ? 'text-xs font-medium text-rose-700 dark:text-rose-300' : 'text-xs text-emerald-700 dark:text-emerald-300'}>{p.valuation}</div>
                    </div>
                  )}
                </TableCell>
              ))}
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </Card>
  )
}
