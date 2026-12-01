import { describe, expect, it } from 'vitest'
import en from './locales/en.json'
import { moduleTextFiles, withModuleTexts } from './module-texts'

describe('module texts', () => {
  it('adds a module text group next to the core texts', () => {
    const all = withModuleTexts(
      { app: { name: 'SchoolMS' } },
      {
        'library/locales/en.json': { library: { title: 'Library' } },
      }
    )
    expect(all).toEqual({
      app: { name: 'SchoolMS' },
      library: { title: 'Library' },
    })
  })

  it('refuses a module that takes a group already used', () => {
    expect(() =>
      withModuleTexts({ app: {} }, { 'x/locales/en.json': { app: {} } })
    ).toThrow('x/locales/en.json: the text group "app" is already used.')
  })

  it('works with the modules that are installed now', () => {
    expect(() => withModuleTexts(en, moduleTextFiles)).not.toThrow()
  })
})
