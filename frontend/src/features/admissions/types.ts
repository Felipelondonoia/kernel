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
  access: 'invitation' | 'open'
  needs_invitation: boolean
  invitation: { guardian_name: string; email: string; academic_level_id: number | null } | null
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
  invitation?: string
}

export type DocStatus = 'pending' | 'approved' | 'rejected'

export interface TrackDocument extends Requirement {
  document: { id?: number; file_name: string; size?: number; status: DocStatus; status_label: string; comment: string | null; uploaded_at: string | null } | null
}

export type ApplicantStatus = 'submitted' | 'in_process' | 'admitted' | 'waitlisted' | 'rejected' | 'enrolled' | 'withdrawn'

export type PaymentStatus = 'pending' | 'verified' | 'rejected'

export interface PaymentSupport {
  id?: number
  file_name: string
  amount: number
  paid_on: string
  reference: string | null
  status: PaymentStatus
  status_label: string
  comment: string | null
  uploaded_at: string | null
  reviewed_at: string | null
}

export interface PaymentProgress {
  expected: number | null
  verified: number
  pending: number
  complete: boolean
}

export interface Appointment {
  at: string | null
  place: string | null
  user_id?: number | null
  user?: string | null
}

export interface TestQuestion {
  key: string
  text: string
  type: 'text' | 'scale'
}

export interface Invitation {
  id: number
  guardian_name: string
  email: string
  level: string | null
  state: 'sent' | 'used' | 'expired' | 'failed'
  sent_count: number
  last_sent_at: string | null
  expires_at: string
  used_at: string | null
  by: string | null
  applicant: { id: number; code: string; name: string } | null
}

export interface InviteResult {
  invitation: Invitation
  url: string
  mail_sent: boolean
}

export interface Tracking {
  code: string
  name: string
  level: string
  academic_period: string
  status: ApplicantStatus
  status_label: string
  message: string
  appointments: { psychology: { at: string; place: string | null } | null; coordination: { at: string; place: string | null } | null }
  commitments: { items: string[]; accepted: boolean } | null
  payment: (PaymentProgress & { instructions: string | null; supports: PaymentSupport[]; can_upload: boolean }) | null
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
  settings: { open: boolean; message: string | null; access: 'invitation' | 'open'; payment_instructions: string | null }
  interview_test: TestQuestion[] | null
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
  coord_at: string | null
  route: { interview: boolean; validated: boolean; payment: PaymentProgress | null }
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
  invited: boolean
  appointments: { psychology: Appointment; coordination: Appointment }
  staff: { psychology: { id: number; name: string }[]; coordination: { id: number; name: string }[] } | null
  interview: {
    done_at: string | null
    by: string | null
    concept: Concept | null
    concept_label: string | null
    recommendations: string | null
    test: (TestQuestion & { answer: string | number | null })[] | null
    notes: string | null
    template: TestQuestion[] | null
  }
  validation: { at: string | null; by: string | null; result: ValidationResult | null; result_label: string | null; notes: string | null; commitments: string[]; accepted: boolean }
  payment: PaymentProgress & { supports: PaymentSupport[] }
  blockers: string[]
  decision: { by: string | null; at: string | null; note: string | null }
  free_seats: number
  groups: { id: number; code: string; name: string; free: number }[]
  enrollment: { id: number; group: string | null; student_id: number | null } | null
  events: { action: string; comment: string | null; by: string; at: string | null }[]
  can: { review: boolean; upload: boolean; schedule: boolean; interview: boolean; validate: boolean; decide: boolean; verify_payment: boolean; upload_payment: boolean; enroll: boolean; withdraw: boolean }
}

export interface EnrollResult {
  student_id: number
  enrollment_id: number
  group: string
  account: { email: string; temporary_password: string | null; existing: boolean } | null
  applicant: ApplicantDetail
}

export type Concept = 'favorable' | 'favorable_with_notes' | 'not_favorable'
export type ValidationResult = 'approved' | 'with_commitments' | 'not_approved'
