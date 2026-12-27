import type { AssessmentPeriod, GradingScale, PeriodOverride } from '@/features/grades/types'

export type StudentStatus = 'active' | 'withdrawn' | 'graduated' | 'inactive'

export interface StudentPerson {
  id: number
  document_type: string
  document_number: string
  first_name: string
  middle_name: string | null
  last_name: string
  second_last_name: string | null
  birth_date: string | null
  sex: 'F' | 'M' | 'X' | null
  email: string | null
  phone: string | null
  mobile: string | null
  address: string | null
  city: string | null
  emergency_contact_name: string | null
  emergency_contact_phone: string | null
}

export interface StudentEnrollment {
  id: number
  status: 'enrolled' | 'withdrawn'
  academic_period_id: number
  group: { id: number; code: string; name: string; level: string | null } | null
  enrolled_at: string | null
  withdrawn_at: string | null
  withdrawal_reason: string | null
}

export interface StudentGuardian {
  id: number
  full_name: string
  relationship: string
  relationship_label: string
  is_primary: boolean
  lives_with_student: boolean
  can_pick_up: boolean
  is_financial_responsible: boolean
  occupation: string | null
  workplace: string | null
  person: {
    document_type: string | null
    document_number: string | null
    first_name: string
    middle_name: string | null
    last_name: string
    second_last_name: string | null
    mobile: string | null
    phone: string | null
    email: string | null
    address: string | null
    city: string | null
  }
  siblings: { id: number; full_name: string }[]
}

export interface StudentProfile {
  blood_type: string | null
  health_insurer: string | null
  medical_conditions: string | null
  allergies: string | null
  medications: string | null
  has_disability: boolean
  support_needs: string | null
  socioeconomic_stratum: number | null
  sisben_group: string | null
  ethnic_group: string | null
  is_conflict_victim: boolean
  lives_with: string | null
}

export interface StudentPermissions {
  update: boolean
  change_status: boolean
  enroll: boolean
  view_sensitive: boolean
  update_sensitive: boolean
  view_contact: boolean
  view_observations: boolean
  create_observation: boolean
}

export interface Student {
  id: number
  student_code: string
  full_name: string
  sort_name: string
  status: StudentStatus
  status_label: string
  age: number | null
  admission_date: string | null
  previous_school?: string | null
  enrollment: StudentEnrollment | null
  person: StudentPerson
  guardians?: StudentGuardian[]
  profile?: StudentProfile | null
  permissions?: StudentPermissions
}

export interface StudentListMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
  academic_period: { id: number; name: string } | null
  can_create: boolean
  can_import: boolean
}

export interface GroupOption {
  id: number
  code: string
  name: string
  level: { id: number; name: string }
  campus: string
  shift: string
  capacity: number
  enrolled: number
}

export interface Observation {
  id: number
  type: 'academica' | 'convivencia' | 'positiva' | 'general'
  type_label: string
  observed_on: string
  description: string
  actions_taken: string | null
  is_confidential: boolean
  author: string | null
  created_at: string
  can_update: boolean
}

export interface TimelineItem {
  date: string
  kind: string
  event: string
  title: string
  detail: string | null
  actor: string | null
}

export interface StudentGradeSubject {
  sse_id: number
  offering_id: number
  status: 'active' | 'transferred'
  subject: { code: string; name: string }
  group: string | null
  teacher: string | null
  periods: { assessment_period_id: number; weight: number; score: number | null; complete: boolean; level: string | null; hidden: boolean; override?: PeriodOverride | null }[]
  final: { score: number | null; complete: boolean; level: string | null; passes: boolean | null }
}

export interface StudentGrades {
  enrollments: { academic_period_id: number; period: string; group: string | null; status: string }[]
  report: {
    academic_period_id: number
    published_only: boolean
    assessment_periods: AssessmentPeriod[]
    scale: GradingScale
    subjects: StudentGradeSubject[]
  } | null
}

export interface ImportResult {
  total: number
  valid: number
  created: number
  dry_run: boolean
  academic_period: string
  errors: { row: number; column: string; message: string }[]
  preview: { document: string; name: string; group: string | null; guardian: string | null }[]
}
