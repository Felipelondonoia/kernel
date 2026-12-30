export type Visibility = 'private' | 'area' | 'institution'
export type ResourceFormat = 'document' | 'presentation' | 'spreadsheet' | 'image' | 'audio' | 'video' | 'link'
type Ref = { id: number; name: string } | null

export interface ResourceRow {
  id: number
  title: string
  description: string | null
  kind: 'file' | 'link'
  format: ResourceFormat
  file_name: string | null
  size: number | null
  url: string | null
  tags: string[]
  competence: string | null
  dba: string | null
  visibility: Visibility
  visibility_label: string
  subject: Ref
  level: Ref
  owner: string | null
  is_mine: boolean
  uses: number
  rating_avg: number
  rating_count: number
  my_rating: number | null
  featured: boolean
  removed: { at: string; reason: string | null } | null
  created_at: string | null
  can: { edit: boolean; rate: boolean; curate: boolean; share: boolean }
}

export interface ResourceDetail extends ResourceRow {
  my_comment: string | null
  ratings: { user: string | null; stars: number; comment: string; at: string }[]
  shares: { id: number; offering_id: number; label: string; note: string | null; at: string }[]
  units: number
}

export interface Page<T> { rows: T[]; total: number; page: number; last_page: number }

export interface ResourceOptions {
  subjects: { id: number; name: string }[]
  levels: { id: number; name: string }[]
  offerings: { id: number; label: string; subject_id: number; level_id: number | null }[]
  visibility: { value: Visibility; label: string }[]
  accept: string[]
  max_kb: number
  can: { curate: boolean; contribute: boolean }
}

export type QuestionType = 'single' | 'true_false' | 'short'
export type Difficulty = 'easy' | 'medium' | 'hard'

export interface BankQuestion {
  id: number
  type: QuestionType
  type_label: string
  prompt: string
  options: { text: string; correct: boolean }[] | null
  accepted_answers: string[] | null
  points: number
  topic: string | null
  difficulty: Difficulty
  difficulty_label: string
  visibility: Visibility
  subject: Ref
  level: Ref
  owner: string | null
  is_mine: boolean
  uses: number
  removed: { at: string; reason: string | null } | null
  can: { edit: boolean; curate: boolean }
}

export interface StudentResourceGroup {
  subject: string
  items: {
    share_id: number
    title: string
    description: string | null
    kind: 'file' | 'link'
    format: ResourceFormat
    file_name: string | null
    size: number | null
    url: string | null
    note: string | null
    teacher: string | null
    at: string
  }[]
}
