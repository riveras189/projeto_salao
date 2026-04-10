import test from 'node:test'
import assert from 'node:assert/strict'
import { maskCpf, maskPhone, normalizeApiUrl } from './utils'

test('maskPhone applies mobile mask', () => {
  assert.equal(maskPhone('11987654321'), '(11) 98765-4321')
})

test('maskCpf applies cpf mask', () => {
  assert.equal(maskCpf('12345678900'), '123.456.789-00')
})

test('normalizeApiUrl trims trailing slash', () => {
  assert.equal(normalizeApiUrl('http://192.168.0.10:8080/api/'), 'http://192.168.0.10:8080/api')
})

test('normalizeApiUrl falls back to localhost', () => {
  assert.equal(normalizeApiUrl(''), 'http://localhost:8080/api')
})
