/**
 * Locale negotiation for the unauthenticated web sign-in pages.
 * Only accept languages advertised by the server, never arbitrary bundle names.
 */
export interface AuthLanguage {
  code: string
  name: string
}

declare global {
  interface Window {
    auth_languages?: AuthLanguage[]
    auth_default_language?: string | null
  }
}

const STORAGE_KEY = 'auth_language'

/** Match a BCP 47 browser language to an InvoiceShelf locale code. */
export function matchAuthLocale(language: string, supported: readonly string[]): string | undefined {
  const tag = language.toLowerCase().replace(/_/g, '-')
  const exact = supported.find(code => code.toLowerCase().replace(/_/g, '-') === tag)
  if (exact) return exact

  const parts = tag.split('-')
  const base = parts[0]
  if (base === 'zh' && (parts.includes('hans') || parts.includes('cn') || parts.includes('sg'))) {
    return supported.includes('zh_CN') ? 'zh_CN' : supported.find(code => code === 'zh')
  }
  return supported.find(code => code.toLowerCase() === base)
}

/** Explicit choice > configured default > browser preferences > English. */
export function resolveAuthLocale(
  supported: readonly string[],
  saved: string | null,
  configured: string | null,
  browser: readonly string[],
): string {
  for (const candidate of [saved, configured, ...browser]) {
    if (!candidate) continue
    const match = matchAuthLocale(candidate, supported)
    if (match) return match
  }
  return 'en'
}

/** Read the preference safely, including when browser storage is blocked. */
export function preferredAuthLocale(): string {
  let saved: string | null = null
  try {
    saved = localStorage.getItem(STORAGE_KEY)
  } catch {
    // The browser's preferences still work without storage.
  }
  return resolveAuthLocale(
    (window.auth_languages ?? []).map(language => language.code),
    saved,
    window.auth_default_language ?? null,
    navigator.languages?.length ? navigator.languages : [navigator.language],
  )
}

/** Remember only an explicit sign-in language, not an account's language. */
export function rememberAuthLocale(locale: string): void {
  try {
    localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    // The selection still applies to the current page.
  }
}

/** Show language names in their own language, even before a user signs in. */
export function authLanguageName(language: AuthLanguage): string {
  const tag = language.code.replace(/_/g, '-')
  try {
    return new Intl.DisplayNames([tag], { type: 'language' }).of(tag) ?? language.name
  } catch {
    return language.name
  }
}
