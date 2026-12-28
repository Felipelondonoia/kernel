export type AiFeature = 'plan_draft' | 'quiz_questions' | 'report_comment' | 'submission_feedback' | 'commission_minutes' | 'piar_easy_read'

export interface AiFeatureStatus { available: boolean; reason: string | null; message: string | null }

export interface AiStatus {
  configured: boolean
  enabled: boolean
  provider?: 'anthropic' | 'openai' | 'fake'
  model: string
  simulated: boolean
  monthly_budget_usd: number
  month_spent_usd: number
  features: Record<AiFeature, AiFeatureStatus>
}

export interface AiDraft<T> { generation_id: number; draft: T; context?: Record<string, unknown> }

export interface PlanDraft {
  competencies: string; standards: string; dba: string; criteria: string; evidences: string; methodology: string; resources: string
  performance_levels: Record<string, string>
  units: { title: string; topics: string; starts_on: string; ends_on: string }[]
}

export interface QuestionDraft {
  type: 'single' | 'true_false' | 'short'
  prompt: string
  points: number
  options: { text: string; correct: boolean }[] | null
  accepted_answers: string[] | null
}

export interface FeedbackDraft {
  feedback: string
  suggested_levels: { criterion_id: number; criterion: string; level_index: number; level: string; reason: string }[]
  has_file: boolean
}

export interface MinutesDraft {
  introduction: string; general_analysis: string
  cases: { student: string; situation: string; recommendation: string }[]
  commitments: string[]; closing: string
}

export interface EasyRead { summary: string; school_actions: string[]; family_actions: string[]; student_actions: string[]; approved_by?: string; approved_at?: string; ai_assisted?: boolean }

export interface AiTemplateInfo { key: AiFeature; version: string; label: string; description: string; module: string }

export interface AiSettings { enabled: boolean; features: Record<AiFeature, boolean>; monthly_budget_usd: number }

export interface AiUsage {
  month: string
  summary: { total: number; completed: number; failed: number; accepted: number; discarded: number; tokens: number; cost_usd: number; cost_cop: number; budget_usd: number; cop_per_usd: number }
  by_feature: { feature: AiFeature; label: string; total: number; completed: number; failed: number; accepted: number; discarded: number; tokens: number; cost_usd: number }[]
  generations: { id: number; created_at: string; user: string | null; feature: AiFeature; label: string; template_version: string; model: string | null; status: 'completed' | 'failed'; error_code: string | null; tokens: number; cost_usd: number; duration_ms: number; anonymized_count: number; decision: 'pending' | 'accepted' | 'discarded' }[]
  meta: { current_page: number; last_page: number; total: number }
}
