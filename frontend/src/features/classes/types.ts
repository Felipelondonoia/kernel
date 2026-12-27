export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused'
export type NoteTone = 'positive' | 'negative' | 'neutral'

export interface OfferingRef {
  id: number
  subject: { id: number; code: string; name: string }
  group: { id: number; code: string; name: string; level: string | null } | null
  teacher: string | null
}

export interface MyDayClass {
  schedule_id: number
  start_time: string
  end_time: string
  classroom: { code: string; name: string } | null
  offering: OfferingRef
  students_count: number
  session: { id: number; attendance_taken: boolean; absent: number; late: number; notes: number; has_homework: boolean; topic: string | null } | null
  can_record: boolean
  blocked_reason: string | null
}

export interface PendingClass {
  date: string
  schedule_id: number
  start_time: string
  subject: string
  group: string | null
}

export interface MyDay {
  date: string
  today: string
  is_today: boolean
  teacher: { id: number; name: string | null }
  classes: MyDayClass[]
  previous_class_date: string | null
  next_class_date: string | null
  pending: PendingClass[]
}

export interface SessionNote {
  id: number
  type: string
  label: string
  tone: NoteTone
  description: string | null
  in_observer: boolean
  author: string | null
  created_at: string
  can_delete: boolean
  /** Caso de convivencia abierto desde esta novedad. */
  case?: { id: number; code: string } | null
  /** Solo en novedades aún no sincronizadas. */
  pending?: boolean
}

export interface SessionStudent {
  sse_id: number
  student: { id: number; code: string; name: string; short_name: string; piar?: boolean }
  status: AttendanceStatus
  recorded: boolean
  note: string | null
  withdrawn: boolean
  notes: SessionNote[]
}

export interface ClassSessionDetail {
  id: number
  date: string
  start_time: string
  end_time: string
  classroom: { code: string; name: string } | null
  offering: OfferingRef
  corte: { id: number; name: string; status: string } | null
  attendance_taken_at: string | null
  topic: string | null
  diary: string | null
  homework: string | null
  homework_due_on: string | null
  /** Unidades del plan del corte que cubren la fecha de la clase (módulo Planear). */
  planned_units?: { id: number; title: string; topics: string | null }[]
  assessment: { id: number; title: string; weight: number; deleted: boolean } | null
  students: SessionStudent[]
  note_types: { value: string; label: string; tone: NoteTone }[]
  can_record: boolean
  blocked_reason: string | null
  can_correct: boolean
  can_create_assessment: boolean
  /** Porcentaje libre del corte para una nueva actividad. */
  assessment_weight_available: number | null
}

export interface AttendanceOverview {
  date: string
  today: string
  is_past_or_today: boolean
  totals: { classes: number; taken: number; absent: number; late: number }
  classes: {
    schedule_id: number
    start_time: string
    end_time: string
    offering: OfferingRef
    session_id: number | null
    attendance_taken: boolean
    absent: number
    late: number
    excused: number
  }[]
  previous_class_date: string | null
  next_class_date: string | null
}

export interface StudentAttendance {
  academic_period: { id: number; name: string }
  totals: { sessions: number; absent: number; late: number; excused: number; attendance_rate: number | null }
  by_subject: { subject: string; sessions: number; absent: number; late: number; excused: number; attendance_rate: number | null }[]
  events: { date: string; time: string; subject: string; status: AttendanceStatus; label: string; note: string | null }[]
  notes: { id: number; date: string; subject: string; type: string; label: string; tone: NoteTone; description: string | null; author: string | null }[]
}

export interface NoteInput {
  student_id: number
  type: string
  description?: string | null
  to_observer?: boolean
  client_uuid: string
}
