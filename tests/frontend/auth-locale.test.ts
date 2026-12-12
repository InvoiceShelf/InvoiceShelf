import { test } from 'node:test'
import assert from 'node:assert/strict'
import { matchAuthLocale, resolveAuthLocale } from '../../resources/scripts/utils/auth-locale.ts'

const supported = ['en', 'de', 'fr', 'pt', 'pt_BR', 'zh', 'zh_CN', 'ar']

test('regional browser languages select supported bundles', () => {
  assert.equal(matchAuthLocale('de-AT', supported), 'de')
  assert.equal(matchAuthLocale('pt-BR', supported), 'pt_BR')
  assert.equal(matchAuthLocale('pt-PT', supported), 'pt')
  assert.equal(matchAuthLocale('zh-Hans-SG', supported), 'zh_CN')
  assert.equal(matchAuthLocale('zh-Hant-TW', supported), 'zh')
  assert.equal(matchAuthLocale('ar-SA', supported), 'ar')
})

test('explicit selection overrides server and browser', () => {
  assert.equal(resolveAuthLocale(supported, 'fr', 'de', ['en-US']), 'fr')
})

test('server default overrides browser when configured', () => {
  assert.equal(resolveAuthLocale(supported, null, 'de', ['en-US']), 'de')
})

test('invalid saved and configured locales fall through to browser preferences', () => {
  assert.equal(resolveAuthLocale(supported, '../de', 'xx', ['es-MX', 'de-AT']), 'de')
})

test('unsupported languages fall back to English', () => {
  assert.equal(resolveAuthLocale(supported, null, null, ['xx']), 'en')
  assert.equal(resolveAuthLocale(supported, null, null, []), 'en')
})
