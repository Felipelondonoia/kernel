export type Bucket = 'current' | 'd30' | 'd60' | 'd90' | 'd90plus'
export type Method = 'cash' | 'transfer' | 'deposit' | 'card' | 'other'

export interface Settings {
  late_fee_percent: number
  grace_days: number
  require_clearance: boolean
  bank_name: string | null
  bank_account: string | null
  bank_account_type: string | null
  instructions: string | null
}

export interface PortfolioTotals {
  balance: number
  overdue: number
  buckets: Record<Bucket, number>
  students: number
  overdue_students: number
}

export interface Overview {
  academic_period: { id: number; name: string } | null
  month: { collected: number; payments: number; by_method: Partial<Record<Method, number>> }
  billed_to_date: number
  collected_to_date: number
  rate: number | null
  portfolio: PortfolioTotals
  by_level: { level: string; billed: number; collected: number; overdue: number; rate: number | null }[]
  months: { month: string; label: string; collected: number }[]
  periods: { id: number; name: string }[]
  settings: Settings
  can: { manage: boolean; collect: boolean; void: boolean; reports: boolean }
}

export interface PortfolioRow {
  student_id: number
  name: string
  code: string
  group: string | null
  level_id: number | null
  balance: number
  overdue: number
  buckets: Record<Bucket, number>
  days: number
  bucket: Bucket
  in_plan: boolean
}

export interface Portfolio {
  totals: PortfolioTotals
  buckets: { key: Bucket; label: string }[]
  rows: PortfolioRow[]
  levels: { id: number; name: string }[]
}

export interface ChargeRow {
  id: number
  academic_period_id: number
  description: string
  concept: string | null
  kind: string | null
  due_on: string
  amount: number
  discount: number
  late_fee: number
  total: number
  paid: number
  balance: number
  status: 'pending' | 'partial' | 'paid' | 'agreement' | 'void'
  status_label: string
  overdue: boolean
  in_plan: boolean
}

export interface PaymentRow {
  id: number
  number: string
  paid_on: string
  amount: number
  method: Method
  method_label: string
  bank_reference: string | null
  status: 'valid' | 'void'
  void_reason: string | null
  received_by: string | null
  applied_to: { description: string | null; amount: number }[]
  student_id?: number
  student?: string
  code?: string
}

export interface Statement {
  student: { id: number; name: string; code: string; group: string | null }
  reference: string
  bank: { name: string | null; account: string | null; type: string | null; instructions: string | null }
  totals: { balance: number; overdue: number; late_fees: number; paid_year: number }
  next_due: { description: string; due_on: string; amount: number } | null
  charges: ChargeRow[]
  payments: PaymentRow[]
  plans: { id: number; total: number; installments: number; status: string; status_label: string; created_at: string; notes: string | null }[]
  clearance: { id: number; number: string; issued_at: string } | null
  can_clear: boolean
  periods: { id: number; name: string }[]
  current_period_id: number | null
  benefits?: { id: number; academic_period_id: number; concept: string; fee_concept_id: number | null; kind: 'percent' | 'fixed'; value: number; reason: string; by: string | null }[]
  subscriptions?: { academic_period_id: number; fee_concept_id: number }[]
  optional_concepts?: { id: number; name: string }[]
  concepts?: { id: number; name: string; kind: string }[]
  can?: { collect: boolean; void: boolean; manage: boolean }
}

export interface Concept {
  id: number | null
  code?: string
  name: string
  kind: 'enrollment' | 'tuition' | 'service' | 'other'
  kind_label?: string
  is_optional: boolean
  late_fee: boolean
  is_active: boolean
}

export interface Schedule {
  id: number | null
  fee_concept_id: number
  concept?: string
  academic_level_id: number | null
  level?: string | null
  amount: number
  installments: number
  first_due_on: string
  charges?: number
}

export interface Configuration {
  academic_period_id: number | null
  periods: { id: number; name: string }[]
  concepts: Concept[]
  kinds: Record<string, string>
  schedules: Schedule[]
  levels: { id: number; name: string }[]
  settings: Settings
  can_manage: boolean
}

export interface BankStatementSummary {
  id: number
  file_name: string
  lines: number
  pending: number
  uploaded_by: string | null
  created_at: string
}

export interface BankLineRow {
  id: number
  posted_on: string
  description: string | null
  reference: string | null
  amount: number
  status: 'unmatched' | 'matched' | 'ignored'
  status_label: string
  payment: string | null
  student: { id: number; name: string; code: string; balance: number } | null
}
