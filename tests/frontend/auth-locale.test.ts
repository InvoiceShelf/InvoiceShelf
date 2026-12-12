import { test } from 'node:test'
import assert from 'node:assert/strict'
import { authLanguageName, matchAuthLocale, preferredAuthLocale, rememberAuthLocale, resolveAuthLocale } from '../../resources/scripts/utils/auth-locale.ts'
import { createLatestRequest } from '../../resources/scripts/utils/latest-request.ts'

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

test('explicit Chinese script and Portuguese region beat generic fallback', () => {
  assert.equal(matchAuthLocale('zh-Hant-CN', supported), 'zh')
  assert.equal(matchAuthLocale('zh-Hans-TW', supported), 'zh_CN')
  assert.equal(matchAuthLocale('pt-Latn-BR-u-nu-latn', supported), 'pt_BR')
  assert.equal(matchAuthLocale('DE_at', supported), 'de')
  assert.equal(matchAuthLocale('../de', supported), undefined)
})

test('only the newest request may activate a locale', async () => {
  const begin = createLatestRequest()
  const old = begin()
  const current = begin()
  assert.equal(current(), true)
  assert.equal(old(), false)
  const another = createLatestRequest()()
  assert.equal(another(), true)
  assert.equal(current(), true)
})

test('language names use the language itself', () => {
  const nativeName = new Intl.DisplayNames(['de'], { type: 'language', fallback: 'none' }).of('de')
  assert.equal(authLanguageName({ code: 'de', name: 'German' }), nativeName ?? 'German')
  assert.equal(authLanguageName({ code: 'invalid_locale_!', name: 'Fallback' }), 'Fallback')
})

test('saved sign-in locale survives reload and blocked storage falls back', () => {
  const keys = ['window', 'localStorage', 'navigator'] as const
  const descriptors = keys.map(key => Object.getOwnPropertyDescriptor(globalThis, key))
  const stored = new Map<string, string>()
  try {
    Object.defineProperty(globalThis, 'window', {
      configurable: true, value: { auth_languages: supported.map(code => ({ code, name: code })) },
    })
    Object.defineProperty(globalThis, 'navigator', {
      configurable: true, value: { languages: ['de-AT', 'en-US'] },
    })
    Object.defineProperty(globalThis, 'localStorage', {
      configurable: true,
      value: {
        getItem: (key: string) => stored.get(key) ?? null,
        setItem: (key: string, value: string) => stored.set(key, value),
      },
    })
    assert.equal(preferredAuthLocale(), 'de')
    rememberAuthLocale('fr')
    assert.equal(preferredAuthLocale(), 'fr')
    Object.defineProperty(globalThis, 'localStorage', {
      configurable: true, get() { throw new Error('Storage disabled') },
    })
    assert.equal(preferredAuthLocale(), 'de')
    assert.doesNotThrow(() => rememberAuthLocale('fr'))
  } finally {
    keys.forEach((key, index) => {
      const descriptor = descriptors[index]
      if (descriptor) Object.defineProperty(globalThis, key, descriptor)
      else Reflect.deleteProperty(globalThis, key)
    })
  }
})
