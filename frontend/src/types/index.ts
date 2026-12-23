export type Locale = 'fr' | 'en'

export type PlanTier = 'guest' | 'free' | 'premium' | 'enterprise'

export interface User {
  id: number
  name: string
  /** Null for visitors without an account. */
  email: string | null
  is_guest: boolean
  guest_expires_at: string | null
  role: 'user' | 'admin'
  locale: Locale
  email_verified_at: string | null
  profile: {
    company: string | null
    job_title: string | null
    phone: string | null
    timezone: string
  }
  plan: {
    tier: PlanTier
    storage_quota_bytes: number
    max_file_size_bytes: number
    storage_used_bytes: number
  }
  created_at: string
}

export type DocumentKind = 'pdf' | 'image' | 'word' | 'excel' | 'powerpoint' | 'other'

export type ProcessingStatus = 'pending' | 'uploaded' | 'processing' | 'completed' | 'failed' | 'cancelled'

export interface Tag {
  id: number
  name: string
  color: string
  documents_count?: number
}

export interface SavedSignature {
  id: string
  name: string
  type: 'typed' | 'drawn' | 'uploaded'
  font: string | null
  is_default: boolean
  image_url: string
  created_at: string
}

export interface DocumentItem {
  id: string
  name: string
  original_filename: string
  extension: string
  kind: DocumentKind
  mime_type: string
  size_bytes: number
  page_count: number | null
  status: ProcessingStatus
  folder_id: string | null
  is_favorite: boolean
  tags: Tag[]
  pdf: {
    encrypted: boolean
    version: string | null
    page_size: string | null
    title: string | null
    author: string | null
  }
  thumbnail_url: string | null
  file_url: string
  download_url: string
  created_at: string
  updated_at: string
  last_opened_at: string | null
  deleted_at: string | null
}

export interface Folder {
  id: string
  name: string
  parent_id: string | null
  documents_count?: number
  created_at: string
}

export type ToolCategory = 'edit-sign' | 'organize' | 'convert' | 'optimize' | 'security' | 'other'

export type ToolStatus = 'available' | 'coming_soon' | 'unavailable' | 'disabled'

export interface Tool {
  slug: string
  category: ToolCategory
  phase: number
  engines: string[]
  status: ToolStatus
  account_only: boolean
}

export interface PlanLimits {
  storage_quota_bytes: number
  max_file_size_bytes: number
  daily_task_limit: number | null
}

export type SocialProvider = 'google' | 'github'

export interface ActivityEntry {
  id: number
  action: string
  subject_type: string | null
  subject_id: string | null
  properties: Record<string, unknown>
  created_at: string
}

export interface DashboardData {
  stats: {
    documents_total: number
    pages_total: number
    documents_processed: number
    uploads_last_7_days: number
    storage_used_bytes: number
    storage_quota_bytes: number
    by_kind: Partial<Record<DocumentKind, number>>
  }
  recent_documents: DocumentItem[]
  recent_activity: ActivityEntry[]
}

export interface Paginated<T> {
  data: T[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export interface DocumentFilters {
  q?: string
  kind?: DocumentKind | ''
  folder?: string | null
  tag?: number | null
  favorites?: boolean
  trashed?: boolean
  recent?: boolean
  from?: string
  to?: string
  sort?: 'name' | 'size_bytes' | 'created_at' | 'updated_at' | 'last_opened_at'
  direction?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export type ToolSlug = 'merge-pdf' | 'split-pdf' | 'organize-pages' | 'rotate-pages' | 'delete-pages' | 'extract-pages' | 'compress-pdf'

export interface ProcessingTask {
  id: string
  tool: string
  status: ProcessingStatus
  progress: number
  options: Record<string, unknown>
  result: {
    original_bytes?: number
    output_bytes?: number
    reduction_percent?: number
    already_optimized?: boolean
    parts?: number
    pages?: number
    [key: string]: unknown
  }
  error_code: string | null
  error_message: string | null
  inputs: { id: string; name: string; kind: DocumentKind; page_count: number | null; deleted: boolean }[]
  outputs: DocumentItem[]
  download_url: string | null
  created_at: string
  started_at: string | null
  finished_at: string | null
}

export interface Workflow {
  id: string
  name: string
  description: string | null
  is_active: boolean
  steps: { id: number; position: number; tool: string; options: Record<string, unknown> }[]
  created_at: string
  updated_at: string
}

export interface OrganizePage {
  document_id?: string
  page?: number
  blank?: boolean
  rotate?: number
}

export type SignatureItem = SavedSignature
