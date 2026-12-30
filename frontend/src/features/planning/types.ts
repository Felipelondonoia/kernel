import type { AssessmentPeriod, Category, OfferingInfo, ScaleLevel } from '@/features/grades/types'

export type PlanStatus = 'draft' | 'submitted' | 'approved' | 'returned'
export type PlanStatusOrNone = PlanStatus | 'none'

export interface OverviewRow {
  offering: OfferingInfo
  statuses: Record<string, PlanStatusOrNone>
  plan: { id: number; status: PlanStatus; units: number; submitted_at: string | null; updated_at: string } | null
  activities: { count: number; weight: number }
}

export interface PlanningOverview {
  assessment_periods: AssessmentPeriod[]
  assessment_period_id: number | null
  counts: Record<PlanStatusOrNone, number>
  rows: OverviewRow[]
  can_review: boolean
  all: boolean
}

export interface PlanUnit {
  id: number
  title: string
  topics: string | null
  starts_on: string
  ends_on: string
  resources?: { id: number; title: string; kind: 'file' | 'link'; format: import('@/features/resources/types').ResourceFormat; url: string | null; file_name: string | null }[]
}

export interface PlanEvent {
  action: string
  label: string
  comment: string | null
  user: string | null
  at: string
}

export interface LessonPlan {
  id: number
  status: PlanStatus
  competencies: string | null
  standards: string | null
  dba: string | null
  criteria: string | null
  evidences: string | null
  methodology: string | null
  resources: string | null
  performance_levels: Record<string, string>
  units: PlanUnit[]
  submitted_at: string | null
  reviewed_at: string | null
  reviewer: string | null
  review_comment: string | null
  updated_at: string
  updated_by: string | null
  events: PlanEvent[]
}

export interface PlanActivity {
  id: number
  title: string
  description: string | null
  category: Category | null
  weight: number
  due_date: string | null
  lesson_plan_unit_id: number | null
  graded_count: number
}

export interface PlanDetail {
  offering: OfferingInfo
  assessment_period: AssessmentPeriod
  assessment_periods: AssessmentPeriod[]
  plan: LessonPlan | null
  levels: ScaleLevel[]
  activities: PlanActivity[]
  weight_total: number
  missing: string[]
  can_edit: boolean
  can_review: boolean
  closed: boolean
}

export interface CopySource {
  id: number
  group: string | null
  period: string
  year: string | null
  teacher: string | null
  status: PlanStatus
  units: number
  activities: number
  same_group: boolean
}

export type PlanContent = Pick<LessonPlan, 'competencies' | 'standards' | 'dba' | 'criteria' | 'evidences' | 'methodology' | 'resources' | 'performance_levels'> & {
  units: { id?: number; title: string; topics: string | null; starts_on: string; ends_on: string }[]
}
