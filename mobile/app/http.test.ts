import test from 'node:test'
import assert from 'node:assert/strict'
import { createRequestInit, httpRequest } from './http'

test('createRequestInit adds auth header and serialized body', () => {
  const init = createRequestInit('abc123', { foo: 'bar' }, { method: 'POST' })

  assert.equal(init.method, 'POST')
  assert.deepEqual(init.headers, {
    'Content-Type': 'application/json',
    Authorization: 'Bearer abc123',
  })
  assert.equal(init.body, JSON.stringify({ foo: 'bar' }))
})

test('httpRequest returns parsed payload on success', async () => {
  const originalFetch = globalThis.fetch
  globalThis.fetch = async () => new Response(JSON.stringify({ ok: true }), { status: 200 })

  try {
    const response = await httpRequest<{ ok: boolean }>('http://localhost:8080/api', '/ping')
    assert.equal(response.ok, true)
  } finally {
    globalThis.fetch = originalFetch
  }
})

test('httpRequest throws API message on failure', async () => {
  const originalFetch = globalThis.fetch
  globalThis.fetch = async () => new Response(JSON.stringify({ message: 'Nao autenticado.' }), { status: 401 })

  try {
    await assert.rejects(() => httpRequest('http://localhost:8080/api', '/protected'), /Nao autenticado\./)
  } finally {
    globalThis.fetch = originalFetch
  }
})
