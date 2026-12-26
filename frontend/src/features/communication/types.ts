export interface Counters {
  notifications: number
  messages: number
  announcements: number
}

export interface PageMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface AppNotification {
  id: number
  type: string
  type_label: string
  title: string
  body: string | null
  url: string | null
  read: boolean
  at: string
}

export interface Audience {
  targets: string[]
  level_ids?: number[]
  group_ids?: number[]
}

export interface CommunicationOptions {
  targets: { value: string; label: string }[]
  levels: { id: number; name: string }[]
  groups: { id: number; code: string; name: string; level_id: number }[]
  event_types: { value: string; label: string }[]
  permissions: { publish: boolean; publish_all: boolean; manage_all: boolean; message: boolean; contact_any: boolean; is_family: boolean }
}

export interface ConversationSummary {
  id: number
  student: { id: number; name: string; group: string | null }
  other: { id: number; name: string }
  last_message: { body: string; mine: boolean; at: string } | null
  unread: number
  last_message_at: string
}

export interface ChatMessage {
  id: number
  body: string
  mine: boolean
  at: string
  read: boolean
}

export interface Thread {
  id: number
  side: 'family' | 'staff'
  student: { id: number; name: string; group: string | null }
  other: { id: number; name: string }
  staff_hours: { text: string | null; within: boolean | null; away_message: string | null }
  can_send: boolean
  messages: ChatMessage[]
}

export interface Contact {
  user_id: number | null
  name: string
  kind: 'teacher' | 'institutional' | 'family'
  detail: string
  office_hours: string | null
  has_account?: boolean
}

export interface OfficeHour {
  day: number
  start: string
  end: string
}

export interface MessageSettings {
  office_hours: OfficeHour[]
  away_message: string | null
  text: string | null
}

export interface AnnouncementItem {
  id: number
  title: string
  excerpt: string
  body: string | null
  author: string | null
  published_at: string
  audience: string
  audience_raw: Audience | null
  requires_ack: boolean
  status: 'published' | 'withdrawn'
  withdrawn_at: string | null
  withdraw_reason: string | null
  receipt: { read_at: string | null; acknowledged_at: string | null } | null
  stats: { recipients: number; read: number; acknowledged: number } | null
  can_manage: boolean
}

export interface RecipientRow {
  user: string | null
  type: string
  student: { id: number; name: string; group: string | null } | null
  read_at: string | null
  acknowledged_at: string | null
}

export interface SchoolEvent {
  id: number
  title: string
  description: string | null
  type: string
  type_label: string
  starts_at: string
  ends_at: string | null
  all_day: boolean
  location: string | null
  audience: string
  audience_raw: Audience | null
  author: string | null
  cancelled: boolean
  can_manage: boolean
}

export interface WeeklySummary {
  student: { id: number; name: string; first_name: string; group: string | null }
  week: { start: string; end: string; previous: string; next: string | null; is_current: boolean }
  attendance: {
    classes: number
    present: number
    absent: number
    late: number
    excused: number
    rate: number | null
    incidents: { date: string; subject: string; status: string; label: string }[]
  }
  notes: { positive: number; negative: number; items: { date: string; subject: string; label: string; tone: 'positive' | 'negative' | 'neutral' }[] }
  homework: { subject: string; text: string; assigned_on: string; due_on: string | null }[]
  grades: { published: { name: string; average: number | null; subjects: number }[]; current: { name: string; ends_on: string } | null }
  citations: { scheduled_at: string; place: string }[]
  events: SchoolEvent[]
  unread_announcements: { id: number; title: string }[]
}
