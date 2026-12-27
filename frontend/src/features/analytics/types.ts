export type Risk = 'red' | 'yellow' | 'green'

export type Corte = { id: number; name: string; status: string; starts_on?: string; ends_on?: string }

export type AnalyticsOptions = {
  academic_periods: { id: number; name: string; status: string }[]
  academic_period_id: number
  assessment_periods: Corte[]
  assessment_period_id: number | null
  levels: { id: number; name: string }[]
  groups: { id: number; code: string; name: string; level_id: number; homeroom: boolean }[]
  scope: { all: boolean }
  can: { dashboard: boolean; alerts: boolean; followup: boolean; configure: boolean; commission: boolean; dane: boolean }
  followup_actions: { value: string; label: string }[]
}

export type Filters = { academic_period_id?: number; assessment_period_id?: number; level_id?: number; group_id?: number }

export type Stats = {
  students: number
  average: number | null
  graded: number
  failing: number
  failing_pct: number | null
  failing_students: number
  failing_students_pct: number | null
}

export type RiskCounts = { red: number; yellow: number; green: number; attended: number }

export type Overview = {
  scope: { all: boolean; homeroom_groups: number[] }
  assessment_period: Corte
  partial: boolean
  kpis: Stats & {
    attendance_pct: number | null
    absences: number
    classes: number
    cases: { total: number; type_1: number; type_2: number; type_3: number } | null
    risk: RiskCounts
  }
  levels: { name: string; count: number }[]
  trend: { id: number; name: string; status: string; average: number | null; failing_students_pct: number | null }[]
  by_group: (Stats & { id: number; name: string; level: string; risk_red: number })[]
  by_subject: (Stats & { id: number; name: string })[]
  by_teacher: (Stats & { id: number; name: string; offerings: number })[] | null
  critical: (Stats & { id: number; subject: string; group: string; teacher: string | null })[]
  scale: { min_score: number; max_score: number; passing_score: number; decimals: number }
}

export type Reason = { code: 'failing' | 'absence' | 'coexistence' | 'drop' | 'missing'; severity: Risk; text: string }

export type StudentAlert = {
  student_id: number
  student: string
  student_code: string
  group_id: number
  group: string
  risk: Risk
  reasons: Reason[]
  actions: { code: string; label: string }[]
  metrics: { average: number | null; previous_average: number | null; failing: number; subjects: number; absence_pct: number | null; absent: number; classes: number; cases: number; missing: number }
  followups: { count: number; last: { action: string; date: string; by: string | null } | null }
}

export type AlertsResponse = {
  assessment_period: Corte
  partial: boolean
  rules: Rules
  counts: RiskCounts
  students: StudentAlert[]
  can_followup: boolean
}

export type Followup = {
  id: number
  level: Risk
  reasons: string[]
  action: string
  action_label: string
  notes: string | null
  due_on: string | null
  assessment_period: string | null
  by: string | null
  at: string
}

export type StudentAlertCard = {
  assessment_period: Corte | null
  assessment_periods: Corte[]
  partial: boolean
  alert: StudentAlert | null
  followups: Followup[]
  actions: { value: string; label: string }[]
  can_followup: boolean
}

export type Rules = {
  red_failing_subjects: number
  yellow_failing_subjects: number
  red_absence_pct: number
  yellow_absence_pct: number
  yellow_score_drop: number
  yellow_missing_work: number
  red_coexistence_type: number
  yellow_coexistence_type: number
  fail_year_subjects: number
}

export type RulesResponse = { rules: Rules; labels: Record<keyof Rules, string>; defaults: Rules }

export type Commission = {
  group: { id: number; code: string; name: string; level: string; homeroom_teacher: string | null }
  academic_period: { id: number; name: string }
  assessment_period: Corte | null
  final: boolean
  projection: boolean
  partial_view: boolean
  rule: { fail_year_subjects: number; passing_score: number }
  subjects: { offering_id: number; name: string; teacher: string | null }[]
  students: { student_id: number; student: string; code: string; scores: Record<string, number | null>; average: number | null; failing: number; status: 'promoted' | 'pending' | 'not_promoted' | null; status_label: string | null; rank: number | null }[]
  by_subject: { offering_id: number; average: number | null; failing: number }[]
  summary: { students: number; with_failing: number; promoted: number; pending: number; not_promoted: number }
  scale: { passing_score: number; decimals: number }
}

export type Dane = {
  academic_period: { id: number; name: string; starts_on: string }
  reference_date: string
  year_complete: boolean
  rule: { fail_year_subjects: number }
  by_sex: { rows: { level: string; female: number; male: number; unknown: number; total: number }[]; total: { female: number; male: number; unknown: number; total: number } }
  by_age: { ages: number[]; rows: { level: string; ages: Record<string, number>; unknown: number; total: number }[] }
  results: {
    rows: { level: string; enrolled: number; promoted: number; pending: number; not_promoted: number; withdrawn: number }[]
    total: { enrolled: number; promoted: number; pending: number; not_promoted: number; withdrawn: number }
  }
}
