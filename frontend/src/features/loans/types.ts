export type BookingStatus = 'reserved' | 'delivered' | 'returned' | 'cancelled'
export type ItemStatus = 'available' | 'maintenance' | 'retired'

export interface LoanItem {
  id: number
  code: string
  name: string
  category: string
  category_label: string
  serial: string | null
  description: string | null
  status: ItemStatus
  status_label: string
  status_note: string | null
  campus: { id: number; name: string } | null
}

export interface InventoryItem extends LoanItem {
  holder: { name: string | null; overdue: boolean } | null
  loans: number
}

export interface Room { id: number; name: string; code: string; type: string; capacity: number; campus: string | null; campus_id: number }

export interface LoanOptions {
  rooms: Room[]
  campuses: { id: number; name: string }[]
  categories: { value: string; label: string }[]
  item_statuses: { value: ItemStatus; label: string }[]
  periods: { label: string; start: string; end: string }[]
  offerings: { id: number; label: string }[]
  people: { id: number; name: string }[]
  today: string
  max_days: number
  can: { manage: boolean }
}

export interface Availability {
  rooms: { id: number; busy: string | null }[]
  items: (LoanItem & { busy: string | null })[]
}

export interface BookingRow {
  id: number
  date: string
  start: string
  end: string
  status: BookingStatus
  status_label: string
  overdue: boolean
  requester: { id: number; name: string | null }
  is_mine: boolean
  room: { id: number; name: string } | null
  items: { id: number; code: string; name: string; category: string }[]
  offering: string | null
  purpose: string | null
  delivered_at: string | null
  returned_at: string | null
  return_condition: 'ok' | 'issue' | null
  return_notes: string | null
  cancel_reason: string | null
  can: { cancel: boolean; deliver: boolean; receive: boolean }
}

export interface Agenda {
  date: string
  bookings: BookingRow[]
  classes: { classroom_id: number; start: string; end: string; label: string }[]
}

export interface Desk { to_deliver: BookingRow[]; out: BookingRow[]; overdue: BookingRow[]; returned: BookingRow[] }
