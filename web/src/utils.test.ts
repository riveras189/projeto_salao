import test from 'node:test'
import assert from 'node:assert/strict'
import { maskCpf, maskPhone } from './utils'

test('maskPhone applies mobile mask', () => {
  assert.equal(maskPhone('11987654321'), '(11) 98765-4321')
})

test('maskCpf applies cpf mask', () => {
  assert.equal(maskCpf('12345678900'), '123.456.789-00')
})
