import type { AxiosProgressEvent } from 'axios'
import { ensureCsrfCookie, http } from './http'
import type {
  DashboardData,
  DocumentFilters,
  DocumentItem,
  Folder,
  Paginated,
  Tag,
  Tool,
  ToolCategory,
  User,
} from '@/types'

type Data<T> = { data: T }

export const authApi = {
  async login(payload: { email: string; password: string; remember: boolean }) {
    await ensureCsrfCookie()
    return (await http.post<Data<User>>('/auth/login', payload)).data.data
  },
  async register(payload: { name: string; email: string; password: string; password_confirmation: string; locale: string }) {
    await ensureCsrfCookie()
    return (await http.post<Data<User>>('/auth/register', payload)).data.data
  },
  async logout() {
    await http.post('/auth/logout')
  },
  async user() {
    return (await http.get<Data<User>>('/auth/user')).data.data
  },
  async forgotPassword(email: string) {
    await ensureCsrfCookie()
    return (await http.post<{ message: string }>('/auth/forgot-password', { email })).data
  },
  async resetPassword(payload: { token: string; email: string; password: string; password_confirmation: string }) {
    await ensureCsrfCookie()
    return (await http.post<{ message: string }>('/auth/reset-password', payload)).data
  },
}

export const profileApi = {
  async update(payload: Partial<{ name: string; email: string; locale: string; company: string | null; job_title: string | null; phone: string | null; timezone: string }>) {
    return (await http.patch<Data<User>>('/profile', payload)).data.data
  },
  async updatePassword(payload: { current_password: string; password: string; password_confirmation: string }) {
    return (await http.put<{ message: string }>('/profile/password', payload)).data
  },
}

function cleanParams(filters: DocumentFilters) {
  const params: Record<string, string | number> = {}
  for (const [key, value] of Object.entries(filters)) {
    if (value === undefined || value === null || value === '' || value === false) continue
    params[key] = value === true ? 1 : (value as string | number)
  }
  return params
}

export const documentsApi = {
  async list(filters: DocumentFilters) {
    return (await http.get<Paginated<DocumentItem>>('/documents', { params: cleanParams(filters) })).data
  },
  async get(id: string) {
    return (await http.get<Data<DocumentItem>>(`/documents/${id}`)).data.data
  },
  async upload(file: File, folderId: string | null, onProgress: (e: AxiosProgressEvent) => void, signal?: AbortSignal) {
    const form = new FormData()
    form.append('file', file)
    if (folderId) form.append('folder_id', folderId)
    return (await http.post<Data<DocumentItem>>('/documents/upload', form, { onUploadProgress: onProgress, signal })).data.data
  },
  async update(id: string, payload: { name?: string; folder_id?: string | null }) {
    return (await http.patch<Data<DocumentItem>>(`/documents/${id}`, payload)).data.data
  },
  async trash(id: string) {
    await http.delete(`/documents/${id}`)
  },
  async restore(id: string) {
    return (await http.post<Data<DocumentItem>>(`/documents/${id}/restore`)).data.data
  },
  async destroy(id: string) {
    await http.delete(`/documents/${id}/force`)
  },
  async emptyTrash() {
    return (await http.delete<{ deleted: number }>('/documents/trash')).data
  },
  async toggleFavorite(id: string) {
    return (await http.post<{ is_favorite: boolean }>(`/documents/${id}/favorite`)).data.is_favorite
  },
  async syncTags(id: string, tags: string[]) {
    return (await http.put<Data<DocumentItem>>(`/documents/${id}/tags`, { tags })).data.data
  },
  async temporaryLink(id: string) {
    return (await http.post<{ url: string; expires_at: string }>(`/documents/${id}/link`)).data
  },
  async markOpened(id: string) {
    await http.post(`/documents/${id}/opened`)
  },
}

export const foldersApi = {
  async list() {
    return (await http.get<Data<Folder[]>>('/folders')).data.data
  },
  async create(name: string, parentId: string | null) {
    return (await http.post<Data<Folder>>('/folders', { name, parent_id: parentId })).data.data
  },
  async update(id: string, payload: { name?: string; parent_id?: string | null }) {
    return (await http.patch<Data<Folder>>(`/folders/${id}`, payload)).data.data
  },
  async destroy(id: string) {
    await http.delete(`/folders/${id}`)
  },
}

export const tagsApi = {
  async list() {
    return (await http.get<Data<Tag[]>>('/tags')).data.data
  },
}

export const toolsApi = {
  async list() {
    return (await http.get<{ categories: ToolCategory[]; tools: Tool[]; favorites: string[] }>('/tools')).data
  },
  async toggleFavorite(slug: string) {
    return (await http.post<{ is_favorite: boolean }>(`/tools/${slug}/favorite`)).data.is_favorite
  },
}

export const dashboardApi = {
  async get() {
    return (await http.get<DashboardData>('/dashboard')).data
  },
}
