export interface ScaleLevel {
  name: string
  min_score: number
  max_score: number
}

export interface GradingScale {
  name: string
  min_score: number
  max_score: number
  passing_score: number
  decimals: number
  rounding_mode: 'half_up' | 'half_even' | 'truncate'
  levels: ScaleLevel[]
}

export interface AssessmentPeriod {
  id: number
  name: string
  sequence: number
  weight: number
  starts_on: string
  ends_on: string
  status: 'open' | 'closed'
  closed_at: string | null
}

export interface OfferingInfo {
  id: number
  subject: { id: number; code: string; name: string }
  group: { id: number; code: string; name: string; level: string | null } | null
  teacher: { id: number; name: string } | null
  academic_period_id: number
}

export interface OfferingProgress {
  assessment_period_id: number
  weight_total: number
  assessments: number
  graded: number
  expected: number
}

export interface GradebookOffering extends OfferingInfo {
  students_count: number
  is_mine: boolean
  progress: OfferingProgress[]
}

export interface GradebookOfferings {
  academic_period: { id: number; name: string }
  assessment_periods: AssessmentPeriod[]
  offerings: GradebookOffering[]
}

export type Category = 'saber' | 'hacer' | 'ser'

export interface Assessment {
  id: number
  title: string
  category: Category | null
  weight: number
  due_date: string | null
  position: number
  graded_count: number
  description?: string | null
  accepts_submissions?: boolean
  has_rubric?: boolean
  quiz?: { published: boolean } | null
  submissions_count?: number
}

/** Nota de corte reemplazada por una recuperación o una homologación. */
export interface PeriodOverride {
  kind: 'recovery' | 'homologation'
  score: number
  original: number | null
  detail: string | null
}

export interface PeriodResult {
  score: number | null
  graded_weight: number
  total_weight: number
  complete: boolean
  level: string | null
  passes: boolean | null
  override?: PeriodOverride | null
}

export interface StudentInfo {
  id: number
  code: string
  name: string
  /** Tiene PIAR aprobado: el docente aplica los ajustes de su asignatura. */
  piar?: boolean
}

export interface GradebookRow {
  sse_id: number
  student: StudentInfo
  grades: Record<string, { score: number | null; comment: string | null }>
  period: PeriodResult
}

export interface Gradebook {
  offering: OfferingInfo
  assessment_period: AssessmentPeriod
  assessment_periods: AssessmentPeriod[]
  assessments: Assessment[]
  weight_total: number
  students: GradebookRow[]
  scale: GradingScale
  can_edit: boolean
  can_request_change: boolean
  changed?: number
}

export interface SummaryRow {
  sse_id: number
  student: StudentInfo
  periods: { assessment_period_id: number; weight: number; score: number | null; complete: boolean; level: string | null; override?: PeriodOverride | null }[]
  final: { score: number | null; complete: boolean; level: string | null; passes: boolean | null }
}

export interface GradebookSummary {
  offering: OfferingInfo
  assessment_periods: AssessmentPeriod[]
  students: SummaryRow[]
  scale: GradingScale
}

export interface GradingConfig {
  academic_period: { id: number; name: string; is_closed: boolean }
  scale: GradingScale
  assessment_periods: AssessmentPeriod[]
  weight_total: number
  can_configure: boolean
  can_close: boolean
  can_approve: boolean
  pending_change_requests: number
}

export interface ClosingIssue {
  offering_id: number
  subject: string
  group: string | null
  teacher: string | null
  problem: string
}

export interface GradeChangeRequest {
  id: number
  status: 'pending' | 'approved' | 'rejected'
  subject: string
  group: string | null
  offering_id: number
  assessment: string
  assessment_period: string
  student: string
  current_score: number | null
  requested_score: number
  reason: string
  requested_by: string
  requested_at: string
  reviewed_by: string | null
  reviewed_at: string | null
  review_notes: string | null
  can_review: boolean
}
