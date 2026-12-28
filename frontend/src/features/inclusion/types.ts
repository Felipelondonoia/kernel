export type PiarStatus = 'in_review' | 'approved' | 'returned'

export interface PiarSummary {
  id: number
  status: PiarStatus
  status_label: string
  version: number
  categories: string[]
  generated_at: string | null
  family_ack_at: string | null
}

export interface PiarListRow {
  student_id: number
  name: string
  code: string
  group: string | null
  piar: PiarSummary | null
}

export interface PiarList {
  mode: 'all' | 'teacher' | 'family'
  academic_period: { id: number; name: string }
  counts: { total: number; in_review: number; approved: number; returned: number; pending_family: number }
  rows: PiarListRow[]
  can_create: boolean
}

export interface Category {
  key: string
  label: string
  disability: boolean
}

export interface Detected extends Category {
  kind: string
  matches: string[]
}

export interface Accommodations {
  extra_time_pct: number
  extra_days: number
  read_aloud: boolean
  large_text: boolean
}

export interface PiarContent {
  generated_at: string
  easy_read?: import('@/features/ai/types').EasyRead
  institution: string
  academic_period: string
  annex1: {
    student: { name: string; document: string; birth_date: string | null; age: number | null; sex: string | null; code: string; grade: string; group: string; campus: string | null; shift: string | null; homeroom_teacher: string | null; admission_date: string | null; previous_school: string | null }
    guardians: { name: string; relationship: string; phone: string | null; primary: boolean; lives_with: boolean }[]
    health: { insurer: string | null; diagnosis: string | null; source: string | null; date: string | null; has_medical_support: boolean; categories: { key: string; label: string; disability: boolean }[]; multiple: boolean }
    education: { history: { year: string; group: string | null; status: string }[]; attendance_pct: number | null }
    reported_by: string
  }
  annex2: {
    characterization: { label: string; text: string }[]
    curricular_flexibility: boolean
    barriers: string[]
    supports: string[]
    curricular: string[]
    didactic: string[]
    evaluative: string[]
    subjects: { offering_id: number; subject: string; area: string | null; teacher: string | null; objectives: string; plan_source: string; area_adjustments: string[] }[]
    home: string[]
    platform: string[]
    review: string
  }
  annex3: {
    commitments: { institution: string[]; family: string[]; student: string[] }
    participants: { name: string; role: string }[]
  }
}

export interface PiarFollowup {
  assessment_periods: { id: number; name: string; status: string }[]
  published_only: boolean
  subjects: { subject: string; teacher: string | null; periods: { assessment_period_id: number; score: number | null; level: string | null; hidden: boolean; valuation: string | null }[] }[]
}

export interface PiarDetail {
  student: { id: number; name: string; code: string; group: string | null }
  academic_period: { id: number; name: string }
  enrolled: boolean
  categories: Category[]
  piar:
    | (PiarSummary & {
        diagnosis: string | null
        diagnosis_source: string | null
        diagnosis_date: string | null
        has_medical_support: boolean
        accommodations: Accommodations
        content: PiarContent
        author: string | null
        reviewer: string | null
        reviewed_at: string | null
        review_comment: string | null
        family_ack_by: string | null
        events: { action: string; comment: string | null; by: string | null; at: string | null }[]
      })
    | null
  followup: PiarFollowup | null
  can: { create: boolean; review: boolean; acknowledge: boolean; see_diagnosis: boolean }
}

export interface DiagnosisInput {
  diagnosis: string
  diagnosis_source?: string
  diagnosis_date?: string
  has_medical_support: boolean
  categories?: string[]
}
