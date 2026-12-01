type Texts = Record<string, unknown>

/**
 * Adds the screen texts that modules bring (resources/js/modules/<key>/locales/en.json)
 * to the core texts. Each module uses its own top-level groups; taking a group that is
 * already used is a mistake, so it stops here (and in the tests) instead of hiding texts.
 */
export function withModuleTexts(
  core: Texts,
  modules: Record<string, Texts>
): Texts {
  const all: Texts = { ...core }
  for (const [file, texts] of Object.entries(modules)) {
    for (const [group, value] of Object.entries(texts)) {
      if (group in all) {
        throw new Error(`${file}: the text group "${group}" is already used.`)
      }
      all[group] = value
    }
  }
  return all
}

export const moduleTextFiles = import.meta.glob<Texts>(
  '../modules/*/locales/en.json',
  { eager: true, import: 'default' }
)
