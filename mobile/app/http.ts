export function createRequestInit(token?: string, body?: unknown, init: RequestInit = {}) {
  return {
    ...init,
    headers: {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: body !== undefined ? JSON.stringify(body) : init.body,
  } satisfies RequestInit
}

export async function httpRequest<T>(baseUrl: string, path: string, token?: string, body?: unknown, init?: RequestInit): Promise<T> {
  const response = await fetch(`${baseUrl}${path}`, createRequestInit(token, body, init))
  const data = await response.json().catch(() => ({}))

  if (!response.ok) {
    throw new Error(data.message ?? 'Erro na requisicao mobile.')
  }

  return data as T
}
