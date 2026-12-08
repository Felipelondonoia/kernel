/** Contratos de la API v1. Compartibles con la app React Native. */

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface Paginated<T> {
  data: T[]
  meta: PaginationMeta
}

export interface ApiErrorBody {
  message: string
  code: string
  errors?: Record<string, string[]>
}

export interface RoleSummary {
  id: number
  name: string
  display_name: string
}

export interface AuthUser {
  id: number
  name: string
  email: string
  must_change_password: boolean
  last_login_at: string | null
  institution: {
    id: number
    name: string
    institution_type: string
    primary_color: string | null
    secondary_color: string | null
  } | null
  person: { id: number; full_name: string } | null
  teacher_id: number | null
  roles: RoleSummary[]
  permissions: string[]
}

export interface User {
  id: number
  name: string
  email: string
  is_active: boolean
  must_change_password: boolean
  institution_id: number | null
  person_id: number | null
  last_login_at: string | null
  created_at: string
  roles?: RoleSummary[]
  direct_permissions?: string[]
}

export interface Role {
  id: number
  name: string
  display_name: string
  description: string | null
  is_system: boolean
  is_active: boolean
  users_count?: number
  permissions?: string[]
  updated_at: string | null
}

export interface PermissionModule {
  module: string
  label: string
  permissions: { name: string; action: string; description: string }[]
}

export interface AuditLog {
  id: number
  event: string
  user: { id: number; name: string } | null
  auditable_type: string | null
  auditable_id: number | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  ip_address: string | null
  created_at: string
}

interface WidgetBase {
  key: string
  title: string
}
export interface KpiWidget extends WidgetBase {
  type: 'kpi'
  value: number
  description?: string
  tone?: 'default' | 'warning' | 'danger'
}
export interface SeriesWidget extends WidgetBase {
  type: 'series'
  data: { label: string; value: number }[]
}
export interface DistributionWidget extends WidgetBase {
  type: 'distribution'
  data: { label: string; value: number }[]
}
export interface ListWidget extends WidgetBase {
  type: 'list'
  items: { label: string; value: string }[]
}
export type DashboardWidget = KpiWidget | SeriesWidget | DistributionWidget | ListWidget

export interface DashboardSummary {
  filters: { from: string; to: string }
  widgets: DashboardWidget[]
  generated_at: string
}

/* ---------- Académico: catálogo, asignaturas, docentes, grupos ---------- */

export interface Option<T = string> {
  value: T
  label: string
}

export interface AcademicPeriod {
  id: number
  name: string
  year: string
  period_type: string
  starts_on: string
  ends_on: string
  status: string
  status_label: string
  is_current: boolean
}

export interface AcademicCatalog {
  academic_periods: AcademicPeriod[]
  programs: { id: number; name: string; levels: { id: number; name: string; sequence: number }[] }[]
  campuses: { id: number; name: string }[]
  shifts: { id: number; name: string }[]
  knowledge_areas: { id: number; name: string }[]
  contract_types: Option[]
  teacher_statuses: Option[]
  document_types: Option[]
  education_levels: string[]
  current_period_id: number | null
  class_minutes: number
}

export interface Subject {
  id: number
  code: string
  name: string
  description: string | null
  knowledge_area: { id: number; name: string } | null
  default_weekly_hours: number
  default_credits: number | null
  is_active: boolean
  teachers_count?: number
}

export interface TeacherPerson {
  id: number
  document_type: string
  document_number: string
  first_name: string
  middle_name: string | null
  last_name: string
  second_last_name: string | null
  birth_date: string | null
  email: string | null
  phone: string | null
  mobile: string | null
  address: string | null
  city: string | null
}

export interface TeacherAssignmentRow {
  assignment_id: number
  offering_id: number
  subject: { id: number; code: string; name: string }
  group: { id: number; code: string; name: string; level: string } | null
  weekly_hours: number
  since: string
}

export interface Teacher {
  id: number
  employee_code: string
  full_name: string
  status: 'active' | 'inactive' | 'on_leave' | 'retired'
  status_label: string
  contract_type: string
  contract_type_label: string
  specialty: string | null
  education_level: string | null
  hire_date: string | null
  max_weekly_hours: number | null
  main_campus?: { id: number; name: string } | null
  person: TeacherPerson
  subjects?: { id: number; code: string; name: string }[]
  user?: { id: number; email: string; is_active: boolean } | null
  period_hours?: number
  assignments?: TeacherAssignmentRow[]
  created_at: string
}

export interface Offering {
  id: number
  subject: { id: number; code: string; name: string; area: string | null }
  weekly_hours: number
  status: string
  scheduled_minutes?: number
  teacher: { id: number; name: string; assigned_since: string; assignment_id: number } | null
}

export interface Group {
  id: number
  code: string
  name: string
  capacity: number
  is_active: boolean
  academic_period: { id: number; name: string; status: string; is_closed: boolean }
  academic_level: { id: number; name: string; program: string }
  campus: { id: number; name: string }
  shift: { id: number; name: string }
  classroom: { id: number; name: string } | null
  homeroom_teacher: { id: number; name: string } | null
  subjects_count?: number
  pending_teachers_count?: number
  weekly_hours?: number
  offerings?: Offering[]
}

export interface TeacherCandidate {
  id: number
  name: string
  employee_code: string
  status: string
  assigned_hours: number
  max_weekly_hours: number | null
  is_current: boolean
  eligible: boolean
  reason: string | null
}

/* ---------- Programación académica ---------- */

export type ScheduleView = 'group' | 'teacher' | 'classroom'

export interface ScheduleBlock {
  id: number
  weekday: number
  start_time: string
  end_time: string
  minutes: number
  valid_from: string
  valid_to: string
  is_override: boolean
  override_reason: string | null
  offering_id: number
  subject: { id: number; code: string; name: string }
  group: { id: number; code: string; name: string } | null
  teacher: { id: number; name: string } | null
  classroom: { id: number; code: string; name: string } | null
}

export interface AvailabilityBlock {
  weekday: number
  start_time: string
  end_time: string
}

export interface ScheduleOfferingSummary {
  offering_id: number
  subject: { id: number; code: string; name: string }
  group: { id: number; code: string } | null
  teacher: { id: number; name: string } | null
  weekly_hours: number
  scheduled_minutes: number
  scheduled_hours: number
}

export interface ScheduleResponse {
  data: ScheduleBlock[]
  meta: {
    view: ScheduleView
    entity: { id: number; label: string; shift?: string; capacity?: number; classroom?: { id: number; name: string } | null; max_weekly_hours?: number | null }
    period: { id: number; name: string; starts_on: string; ends_on: string; is_closed: boolean }
    class_minutes: number
    window: { start: string; end: string }
    availability: AvailabilityBlock[] | null
    offerings: ScheduleOfferingSummary[] | null
    can_edit: boolean
    can_override: boolean
  }
}

export interface ScheduleConflict {
  type: 'group' | 'teacher' | 'period' | 'inactive' | 'classroom' | 'availability' | 'shift' | 'capacity'
  message: string
  overridable: boolean
  schedule_id?: number | null
}

export interface Classroom {
  id: number
  code: string
  name: string
  classroom_type: string
  classroom_type_label: string
  capacity: number
  is_active: boolean
  campus: { id: number; name: string }
  weekly_minutes?: number
}

/* ---------- Horario general (vista maestra) ---------- */

export interface ClassPeriod {
  sequence: number
  start_time: string
  end_time: string
}

export interface MasterSchedule {
  period: { id: number; name: string; is_closed: boolean }
  shift: { id: number; name: string }
  shifts: { id: number; name: string }[]
  days: number[]
  class_periods: ClassPeriod[]
  teachers: { id: number; name: string; short_name: string; availability: AvailabilityBlock[] }[]
  groups: { id: number; code: string; name: string; level: string; classroom: { id: number; code: string } | null }[]
  blocks: ScheduleBlock[]
  pending: { offering_id: number; group_id: number; teacher_id: number | null; subject: { id: number; code: string; name: string }; remaining: number }[]
  can_edit: boolean
  can_override: boolean
}
