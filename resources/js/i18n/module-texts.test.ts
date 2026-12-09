import { describe, expect, it } from 'vitest'
import en from './locales/en.json'
import { moduleTextFiles, withModuleTexts } from './module-texts'

describe('module texts', () => {
  it('adds a module text group next to the core texts', () => {
    const all = withModuleTexts(
      { app: { name: 'SchoolMS' } },
      { 'library/locales/en.json': { library: { title: 'Library' } } }
    )
    expect(all).toEqual({
      app: { name: 'SchoolMS' },
      library: { title: 'Library' },
    })
  })

  it('adds new lines inside a shared group without changing the old ones', () => {
    const core = { activity: { actions: { branch: { created: 'Added' } } } }
    const all = withModuleTexts(core, {
      'library/locales/en.json': {
        activity: { actions: { library: { lent: 'Lent {{label}}' } } },
      },
    })
    expect(all).toEqual({
      activity: {
        actions: {
          branch: { created: 'Added' },
          library: { lent: 'Lent {{label}}' },
        },
      },
    })
    // The core texts object is not changed.
    expect(core).toEqual({
      activity: { actions: { branch: { created: 'Added' } } },
    })
  })

  it('refuses a module that changes a text that exists', () => {
    expect(() =>
      withModuleTexts(
        { app: { name: 'SchoolMS' } },
        { 'x/locales/en.json': { app: { name: 'Other' } } }
      )
    ).toThrow('x/locales/en.json: the text "app.name" exists already.')
    expect(() =>
      withModuleTexts(
        { app: { name: 'SchoolMS' } },
        { 'x/locales/en.json': { app: 'Other' } }
      )
    ).toThrow('x/locales/en.json: the text "app" exists already.')
  })

  it('works with the modules that are installed now', () => {
    expect(() => withModuleTexts(en, moduleTextFiles)).not.toThrow()
  })
})
