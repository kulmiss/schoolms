type Texts = Record<string, unknown>

function isGroup(value: unknown): value is Texts {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function addTexts(into: Texts, add: Texts, file: string, path: string) {
  for (const [key, value] of Object.entries(add)) {
    const where = path === '' ? key : `${path}.${key}`
    const existing = into[key]
    if (existing === undefined) {
      into[key] = value
    } else if (isGroup(existing) && isGroup(value)) {
      into[key] = { ...existing }
      addTexts(into[key] as Texts, value, file, where)
    } else {
      throw new Error(`${file}: the text "${where}" exists already.`)
    }
  }
}

/**
 * Adds the screen texts that modules bring (resources/js/modules/<key>/locales/en.json)
 * to the core texts. A module may add texts anywhere (its own group, or new lines in a
 * shared group such as activity.actions), but never change a text that exists: that
 * stops here (and in the tests) instead of silently replacing it.
 */
export function withModuleTexts(
  core: Texts,
  modules: Record<string, Texts>
): Texts {
  const all: Texts = { ...core }
  for (const [file, texts] of Object.entries(modules)) {
    addTexts(all, texts, file, '')
  }
  return all
}

export const moduleTextFiles = import.meta.glob<Texts>(
  '../modules/*/locales/en.json',
  { eager: true, import: 'default' }
)
