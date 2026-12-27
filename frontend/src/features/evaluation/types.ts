import type { AssessmentPeriod, GradingScale, OfferingInfo } from '@/features/grades/types'

export interface RubricLevel {
  name: string
  score: number
}

export interface RubricCriterion {
  id?: number
  title: string
  weight: number
  descriptors: string[]
}

export interface Rubric {
  id: number
  title: string
  description: string | null
  levels: RubricLevel[]
  criteria: (RubricCriterion & { id: number })[]
  updated_at: string | null
}

export type RubricInput = { title: string; description?: string | null; levels: RubricLevel[]; criteria: RubricCriterion[] }

export interface ActivityHeader {
  assessment: {
    id: number
    title: string
    description: string | null
    category: string | null
    weight: number
    due_date: string | null
    accepts_submissions: boolean
    has_rubric: boolean
    quiz: { published: boolean } | null
  }
  offering: OfferingInfo
  assessment_period: AssessmentPeriod
  scale: GradingScale
  can_manage: boolean
  closed: boolean
}

export interface RubricSheet {
  rubric: Rubric | null
  default_levels: RubricLevel[]
  scored: boolean
  students: { sse_id: number; name: string; levels: Record<string, number>; score: number | null }[]
}

export interface SubmissionInfo {
  id: number
  body: string | null
  file: { name: string; size: number; mime: string } | null
  submitted_at: string
  is_late: boolean
  versions: number
  feedback: string | null
  feedback_at: string | null
}

export type SubmissionStatus = 'missing' | 'submitted' | 'late' | 'reviewed'

export interface SubmissionsInbox {
  counts: { total: number; submitted: number; late: number; missing: number; reviewed: number }
  students: { sse_id: number; name: string; status: SubmissionStatus; submission: SubmissionInfo | null; score: number | null }[]
}

export type QuestionType = 'single' | 'true_false' | 'short'

export interface QuizQuestion {
  id?: number
  type: QuestionType
  prompt: string
  points: number
  options: { text: string; correct: boolean }[] | null
  accepted_answers: string[] | null
}

export interface QuizSettings {
  instructions: string | null
  time_limit_minutes: number | null
  opens_at: string | null
  closes_at: string | null
  shuffle_questions: boolean
  shuffle_options: boolean
  show_results: boolean
}

export interface QuizInfo extends QuizSettings {
  id: number
  published_at: string | null
  questions_count: number
  total_points: number
  questions: (QuizQuestion & { id: number })[] | null
}

export interface QuizOverview {
  quiz: QuizInfo | null
  students: { sse_id: number; name: string; attempt: { id: number; status: 'in_progress' | 'submitted'; score: number | null; started_at: string; submitted_at: string | null; pending_review: boolean } | null }[]
  counts: { total: number; submitted: number; in_progress: number }
}

export interface AttemptQuestion {
  id: number
  type: QuestionType
  prompt: string
  points: number
  answer: number | boolean | string | null
  options: { key: number; text: string }[] | null
  earned?: number
  correct?: number | boolean | string[] | false
}

export interface Attempt {
  id: number
  status: 'in_progress' | 'submitted'
  started_at: string
  deadline_at: string | null
  submitted_at: string | null
  server_now: string
  score: number | null
  answered: number
  questions: AttemptQuestion[]
}

export interface InboxActivity {
  id: number
  offering_id: number
  title: string
  kind: 'quiz' | 'submission'
  subject: string
  group: string | null
  assessment_period: string
  closed: boolean
  due: string | null
  published: boolean | null
  students: number
  received: number
  pending_review: number
}

export interface RecoveryInfo {
  id: number
  activity: string
  due_date: string | null
  status: 'pending' | 'graded'
  original_score: number
  score: number | null
  result_score: number | null
  passed: boolean
  graded_by: string | null
  graded_at: string | null
}

export interface RecoveryRow {
  sse_id: number
  offering_id: number
  student_id: number
  student: string
  original_score: number
  level: string | null
  subject: string
  group: string | null
  teacher: string | null
  recovery: RecoveryInfo | null
  can_edit: boolean
}

export interface RecoveriesOverview {
  assessment_periods: AssessmentPeriod[]
  assessment_period_id: number | null
  rule: { passing_score: number; recovery_cap: number | null; min_score: number; max_score: number }
  can_configure: boolean
  all: boolean
  scale: GradingScale
  counts: { eligible: number; pending: number; graded: number; passed: number }
  rows: RecoveryRow[]
}

export interface HomologationRow {
  student_id: number
  student: string
  group: string | null
  origin_institution: string
  support: string
  cortes: string[]
  subjects: number
  grades: number
  recorded_by: string | null
  updated_at: string
}

export interface StudentHomologations {
  student: { id: number; name: string }
  enrollment: { id: number; group: string | null } | null
  assessment_periods: AssessmentPeriod[]
  origin_institution: string | null
  support: string | null
  scale?: GradingScale
  can_edit?: boolean
  subjects: { sse_id: number; subject: string; scores: Record<string, number>; graded: Record<string, number> }[]
}

export type StudentActivityStatus = 'available' | 'upcoming' | 'closed' | 'in_progress' | 'submitted' | 'reviewed' | 'pending' | 'overdue'

export interface StudentActivity {
  id: number
  title: string
  kind: 'quiz' | 'submission'
  status: StudentActivityStatus
  subject: string
  teacher: string | null
  assessment_period: string
  closed: boolean
  due: string | null
  weight: number
  late: boolean
  score: number | null
  questions: number | null
  time_limit_minutes: number | null
}

export interface StudentActivities {
  student: { id: number; name: string }
  counts: { todo: number; done: number }
  activities: StudentActivity[]
}

interface ActivityBase {
  id: number
  title: string
  description: string | null
  subject: string
  teacher: string | null
  assessment_period: string
  closed: boolean
  due_date: string | null
  weight: number
  /** Ajustes del PIAR aprobado del estudiante (o null). */
  accommodations?: { read_aloud: boolean; large_text: boolean; extra_time_pct: number; extra_days: number } | null
}

export type StudentActivityDetail =
  | (ActivityBase & { kind: 'submission'; submission: SubmissionInfo | null; score: number | null; accept: string[]; max_kb: number; can_submit: boolean })
  | (ActivityBase & { kind: 'quiz'; quiz: QuizInfo; state: 'available' | 'upcoming' | 'closed' | 'in_progress' | 'submitted'; attempt: Attempt | null })
