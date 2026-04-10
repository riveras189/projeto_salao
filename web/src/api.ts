export const API_URL = 'http://localhost:8080/api'

export type LoginResponse = {
  token: string
  user: {
    id: number
    name: string
    email: string
    role: string
  }
}

export async function request<T>(path: string, options: RequestInit = {}, token?: string): Promise<T> {
  const response = await fetch(`${API_URL}${path}`, {
    ...options,
    headers: {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers ?? {}),
    },
  })

  if (!response.ok) {
    const error = await response.json().catch(() => ({ message: 'Erro na requisicao.' }))
    throw new Error(error.message ?? 'Erro na requisicao.')
  }

  return response.json()
}

export function login(email: string, password: string) {
  return request<LoginResponse>('/auth/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  })
}

export function getDashboard(token: string) {
  return request<{
    summary: Record<string, number>
    appointments: Array<{ starts_at: string; client: string; service: string; professional: string }>
  }>('/dashboard', {}, token)
}

export function getList(token: string, resource: string, search?: string) {
  const query = new URLSearchParams()
  if (search) query.set('search', search)
  const suffix = query.toString() ? `?${query.toString()}` : ''
  return request<{ data: Array<Record<string, string | number | null>> }>(`/${resource}${suffix}`, {}, token)
}

export function createItem(token: string, resource: string, payload: Record<string, string | number>) {
  return request<{ data: Record<string, string | number | null> }>(`/${resource}`, {
    method: 'POST',
    body: JSON.stringify(payload),
  }, token)
}

export function getTabDetails(token: string, tabId: number) {
  return request<{
    data: {
      tab: Record<string, string | number | null>
      items: Array<Record<string, string | number | null>>
      payments: Array<Record<string, string | number | null>>
    }
  }>(`/tabs/${tabId}/details`, {}, token)
}

export function addTabItem(token: string, tabId: number, payload: Record<string, string | number>) {
  return request<{ data: unknown }>(`/tabs/${tabId}/items`, {
    method: 'POST',
    body: JSON.stringify(payload),
  }, token)
}

export function checkoutTab(token: string, tabId: number, payload: { discount_amount: number; payments: Array<{ method: string; amount: number }> }) {
  return request<{ data: Record<string, string | number | Array<{ method: string; amount: number }>> }>(`/tabs/${tabId}/checkout`, {
    method: 'POST',
    body: JSON.stringify(payload),
  }, token)
}

export function exportReport(token: string, report: 'sales' | 'stock' | 'finance', format: 'pdf' | 'xlsx') {
  return request<{ export: { url: string; file: string; format: string } }>(`/reports?report=${report}&format=${format}`, {}, token)
}

export function getAuditLogs(token: string, filters: { resource?: string; action?: string; user_id?: string; date_from?: string; date_to?: string }) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value) query.set(key, value)
  })

  return request<{ data: Array<Record<string, string | number | null>> }>(`/audit-logs?${query.toString()}`, {}, token)
}
