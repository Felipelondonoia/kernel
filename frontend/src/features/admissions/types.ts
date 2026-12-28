export interface Requirement {
  id: number
  name: string
  description: string | null
  required: boolean
  level_ids: number[] | null
}

export interface PublicOptions {
  institution: { name: string; code: string }
  open: boolean
  message: string | null
  academic_period: { name: string; starts_on: string } | null
  levels: { id: number; name: string; has_seats: boolean }[]
  requirements: Requirement[]
  relationships: { value: string; label: string }[]
  document_types: string[]
  accept: string[]
  max_kb: number
}

export interface PreregistrationInput {
  academic_level_id: number | ''
  document_type: string
  document_number: string
  first_name: string
  middle_name?: string
  last_name: string
  second_last_name?: string
  birth_date: string
  sex?: string
  address?: string
  previous_school?: string
  health_insurer?: string
  has_disability: boolean
  family_notes?: string
  guardian_document_type: string
  guardian_document_number: string
  guardian_first_name: string
  guardian_last_name: string
  guardian_relationship: string
  guardian_email: string
  guardian_mobile: string
  consent: boolean
  website?: string
}

export type DocStatus = 'pending' | 'approved' | 'rejected'

export interface TrackDocument extends Requirement {
  document: { id?: number; file_name: string; size?: number; status: DocStatus; status_label: string; comment: string | null; uploaded_at: string | null } | null
}

export type ApplicantStatus = 'submitted' | 'interview' | 'admitted' | 'waitlisted' | 'rejected' | 'enrolled' | 'withdrawn'

export interface Tracking {
  code: string
  name: string
  level: string
  academic_period: string
  status: ApplicantStatus
  status_label: string
  message: string
  interview: { at: string; place: string | null } | null
  can_upload: boolean
  documents: TrackDocument[]
  accept: string[]
  max_kb: number
}

export interface Seats {
  level_id: number
  level: string
  groups: number
  capacity: number
  renewals: { pending: number; confirmed: number; enrolled: number }
  applicants: { open: number; admitted: number; waitlisted: number; enrolled: number }
  other_enrolled: number
  free: number
}

export interface PeriodInfo {
  id: number
  name: string
  starts_on: string
  ends_on: string
  status: string
}

export interface Overview {
  setup: { source: PeriodInfo | null; target: PeriodInfo | null; groups?: number; offerings?: number; assigned?: number; cortes?: number; source_groups?: number; ready: boolean }
  settings: { open: boolean; message: string | null }
  public_url: string
  seats: Seats[]
  renewals: Record<string, number>
  applicants: Record<string, number>
  requirements: Requirement[]
  groups: { id: number; code: string; level_id: number; capacity: number; free: number }[]
  levels: { id: number; name: string }[]
  can: { manage: boolean; decide: boolean; setup: boolean; interview: boolean }
}

export type RenewalStatus = 'pending' | 'confirmed' | 'declined' | 'enrolled' | 'graduated'
export type Promotion = 'promoted' | 'pending' | 'not_promoted' | 'graduated'

export interface RenewalRow {
  id: number
  student_id: number
  student: string
  code: string
  from_group: string | null
  from_level: string | null
  proposed_level_id: number | null
  proposed_level: string | null
  promotion: Promotion
  promotion_label: string
  failing_subjects: number
  resolved: boolean
  status: RenewalStatus
  status_label: string
  family_confirmed_at: string | null
  confirmed_by: string | null
  decline_reason: string | null
  group: string | null
  enrollment_id: number | null
}

export interface RenewalList {
  target: { id: number; name: string } | null
  counts: Record<string, number>
  rows: RenewalRow[]
}

export interface FamilyRenewals {
  target: { id: number; name: string; starts_on: string } | null
  guardian?: { mobile: string | null; email: string | null }
  children: (RenewalRow & { name: string; data: { address: string | null; health_insurer: string | null }; can_answer: boolean })[]
}

export interface ApplicantRow {
  id: number
  code: string
  name: string
  level: string
  level_id: number
  guardian: string
  status: ApplicantStatus
  status_label: string
  documents: DocProgress
  interview_at: string | null
  created_at: string | null
}

export interface DocProgress {
  required: number
  approved: number
  pending_review: number
  rejected: number
  missing: string[]
}

export interface ApplicantList {
  target: { id: number; name: string } | null
  counts: Record<string, number>
  rows: ApplicantRow[]
}

export interface ApplicantDetail {
  id: number
  code: string
  status: ApplicantStatus
  status_label: string
  academic_period: string
  level: { id: number; name: string }
  created_at: string | null
  student: { name: string; document_type: string; document_number: string; birth_date: string; age: number; sex: string | null; address: string | null; previous_school: string | null; health_insurer: string | null; has_disability: boolean; family_notes: string | null }
  guardian: { name: string; document: string; relationship: string; email: string; mobile: string }
  consent_at: string | null
  documents: TrackDocument[]
  progress: DocProgress
  interview: { at: string | null; place: string | null; interviewer: string | null; notes: string | null }
  decision: { by: string | null; at: string | null; note: string | null }
  free_seats: number
  groups: { id: number; code: string; name: string; free: number }[]
  enrollment: { id: number; group: string | null; student_id: number | null } | null
  events: { action: string; comment: string | null; by: string; at: string | null }[]
  can: { review: boolean; upload: boolean; interview: boolean; decide: boolean; enroll: boolean; withdraw: boolean }
}

export interface EnrollResult {
  student_id: number
  enrollment_id: number
  group: string
  account: { email: string; temporary_password: string | null; existing: boolean } | null
  applicant: ApplicantDetail
}
