export type CaseStatus = 'open' | 'follow_up' | 'closed'
export type CaseAccess = 'full' | 'reporter' | 'family'
export type StepStatus = 'pending' | 'done' | 'not_applicable'

export interface Option {
  value: string
  label: string
}

export interface CoexistenceOptions {
  types: Option[]
  categories: Option[]
  roles: Option[]
  destinations: Option[]
  parties: Option[]
  managers: { id: number; name: string }[]
  today: string
}

export interface CaseSummary {
  id: number
  code: string
  situation_type: 1 | 2 | 3
  category: string
  category_label: string
  title: string
  status: CaseStatus
  status_label: string
  occurred_on: string
  students: { id: number; name: string; role: string }[]
  responsible: string | null
  steps_total: number
  steps_done: number
  overdue_steps: number
  next_due_on: string | null
  access: CaseAccess
}

export interface CaseListMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
  counts: { open: number; overdue: number; mine: number; referrals: number }
  can_create: boolean
  can_manage: boolean
  can_attend_referrals: boolean
}

export interface CaseStep {
  id: number
  sequence: number
  code: string
  title: string
  guidance: string | null
  responsible: { id: number; name: string } | null
  due_on: string
  status: StepStatus
  status_label: string
  notes: string | null
  completed_at: string | null
  completed_by: string | null
  overdue: boolean
}

export interface Citation {
  id: number
  student: { id: number; name: string }
  guardian: string | null
  scheduled_at: string
  place: string
  reason: string
  status: 'scheduled' | 'attended' | 'missed' | 'cancelled'
  status_label: string
  outcome: string | null
}

export interface Commitment {
  id: number
  party: 'student' | 'guardian' | 'institution'
  party_label: string
  student: { id: number; name: string } | null
  description: string
  due_on: string
  status: 'pending' | 'fulfilled' | 'unfulfilled'
  status_label: string
  review_notes: string | null
}

export interface Referral {
  id: number
  case_id: number
  student: { id: number; name: string }
  destination: string
  destination_label: string
  reason: string
  status: 'sent' | 'received' | 'attended' | 'closed'
  status_label: string
  response: string | null
  has_response: boolean
  sent_by: string | null
  created_at: string
  responded_at: string | null
  can_respond: boolean
  case?: { id: number; code: string; situation_type: number }
}

export interface CaseDetail {
  id: number
  code: string
  access: CaseAccess
  situation_type: 1 | 2 | 3
  type_label: string
  category: string
  category_label: string
  title: string
  occurred_on: string
  status: CaseStatus
  status_label: string
  responsible: { id: number; name: string } | null
  students: { id: number; name: string; code: string; group: string | null; role: string; role_label: string }[]
  steps: CaseStep[]
  description?: string
  place?: string | null
  reporter?: string | null
  reported_at?: string
  source_note?: { label: string; date: string; subject: string; session_id: number } | null
  closing_summary?: string | null
  closed_at?: string | null
  actions?: { id: number; type: 'note' | 'statement' | 'event'; summary: string; body: string | null; student: string | null; author: string | null; created_at: string }[]
  citations?: Citation[]
  commitments?: Commitment[]
  referrals?: Referral[]
  permissions: { manage: boolean; reopen?: boolean }
  options?: { managers: { id: number; name: string }[]; guardians: Record<string, { id: number; name: string; relationship: string | null; is_primary: boolean }[]> } | null
}
