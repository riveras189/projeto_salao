import { API_URL } from './config'
import { httpRequest } from './http'

export type DashboardResponse = {
  summary: Record<string, number>
  appointments: Array<{ starts_at: string; client: string; service: string; professional: string }>
}

export type TabResponse = {
  data: {
    tab: Record<string, string | number | null>
    items: Array<Record<string, string | number | null>>
    payments: Array<Record<string, string | number | null>>
  }
}

export type ListResponse = {
  data: Array<Record<string, string | number | null>>
}

export function request<T>(path: string, token?: string, body?: unknown, init?: RequestInit): Promise<T> {
  return httpRequest<T>(API_URL, path, token, body, init)
}

export function login(payload: { email: string; password: string }) {
  return request<{ token: string }>('/auth/login', undefined, payload, { method: 'POST' })
}

export function getDashboard(token: string) {
  return request<DashboardResponse>('/dashboard', token)
}

export function getTabDetails(token: string, tabId: number) {
  return request<TabResponse>(`/tabs/${tabId}/details`, token)
}

export function getList(token: string, resource: string) {
  return request<ListResponse>(`/${resource}`, token)
}

export function createItem(token: string, resource: string, payload: Record<string, string | number>) {
  return request(`/${resource}`, token, payload, { method: 'POST' })
}

export function addTabItem(token: string, tabId: number, payload: Record<string, string | number>) {
  return request(`/tabs/${tabId}/items`, token, payload, { method: 'POST' })
}

export function checkoutTab(token: string, tabId: number, payload: { discount_amount: number; payments: Array<{ method: string; amount: number }> }) {
  return request(`/tabs/${tabId}/checkout`, token, payload, { method: 'POST' })
}
