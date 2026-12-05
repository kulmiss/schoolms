import { fireEvent } from '@testing-library/react'
import { afterEach, describe, expect, it } from 'vitest'
import { setupHelpSearch, setupPricing, setupTabs, usd } from './landing'

afterEach(() => {
  document.body.innerHTML = ''
})

describe('landing page', () => {
  it('writes US cents as dollars', () => {
    expect(usd(2500)).toBe('$25')
    expect(usd(94620)).toBe('$946.20')
    expect(usd(249000)).toBe('$2,490')
    expect(usd(5)).toBe('$0.05')
  })

  it('switches role tabs by click and by arrow keys', () => {
    document.body.innerHTML = `
      <div data-tabs><div role="tablist">
        <button role="tab" id="t1" aria-controls="p1" aria-selected="true">Owners</button>
        <button role="tab" id="t2" aria-controls="p2" aria-selected="false">Teachers</button>
      </div><div id="p1"></div><div id="p2" hidden></div></div>`
    setupTabs()
    const [t1, t2] = [
      document.getElementById('t1')!,
      document.getElementById('t2')!,
    ]
    fireEvent.click(t2)
    expect(t2).toHaveAttribute('aria-selected', 'true')
    expect(t1).toHaveAttribute('aria-selected', 'false')
    expect(document.getElementById('p1')!.hidden).toBe(true)
    expect(document.getElementById('p2')!.hidden).toBe(false)
    expect(t1.tabIndex).toBe(-1)

    fireEvent.keyDown(t2, { key: 'ArrowRight' })
    expect(t1).toHaveAttribute('aria-selected', 'true')
    expect(document.activeElement).toBe(t1)
    fireEvent.keyDown(t1, { key: 'End' })
    expect(t2).toHaveAttribute('aria-selected', 'true')
  })

  it('shows the price of the chosen period and region', () => {
    const plan = (prices: object, packs: object) =>
      JSON.stringify({ prices, packs }).replace(/"/g, '&quot;')
    document.body.innerHTML = `
      <section data-pricing data-region="C">
        <button data-period="monthly" aria-checked="true">M</button>
        <button data-period="term" aria-checked="false">T</button>
        <button data-period="yearly" aria-checked="false">Y</button>
        <select data-region-select><option value="A">A</option><option value="C" selected>C</option></select>
        <article id="free" data-plan="${plan({ A: { monthly: null, term: null, yearly: null }, C: { monthly: null, term: null, yearly: null } }, { A: { monthly: null }, C: { monthly: null } })}">
          <span data-price>$0</span> <span data-per>free forever</span>
        </article>
        <article id="pro" data-plan="${plan({ A: { monthly: 24900, term: 94620, yearly: 249000 }, C: { monthly: 6900, term: 26220, yearly: 69000 } }, { A: { monthly: 9900, term: 37620, yearly: 99000 }, C: { monthly: 2500, term: 9500, yearly: 25000 } })}">
          <span data-price>$69</span> <span data-per>/ month</span>
          <li data-pack>+500 for <span data-pack-price>$25</span> <span data-pack-per>/ month</span></li>
        </article>
      </section>`
    setupPricing()
    const pro = document.getElementById('pro')!
    const text = (el: Element, sel: string) =>
      el.querySelector(sel)!.textContent

    fireEvent.click(document.querySelector('[data-period="term"]')!)
    expect(text(pro, '[data-price]')).toBe('$262.20')
    expect(text(pro, '[data-per]')).toBe('/ term')
    expect(text(pro, '[data-pack-price]')).toBe('$95')
    expect(document.querySelector('[data-period="term"]')).toHaveAttribute(
      'aria-checked',
      'true'
    )
    expect(text(document.getElementById('free')!, '[data-per]')).toBe(
      'free forever'
    )

    fireEvent.change(document.querySelector('[data-region-select]')!, {
      target: { value: 'A' },
    })
    expect(text(pro, '[data-price]')).toBe('$946.20')

    fireEvent.keyDown(document.querySelector('[data-period="term"]')!, {
      key: 'ArrowRight',
    })
    expect(text(pro, '[data-price]')).toBe('$2,490')
    expect(text(pro, '[data-per]')).toBe('/ year')
    expect(text(pro, '[data-pack-per]')).toBe('/ year')
  })

  it('filters help articles and hides empty topics', () => {
    document.body.innerHTML = `
      <input data-help-search><p data-help-empty hidden>Nothing</p>
      <section id="a" data-help-topic><li data-help-item data-text="take attendance every morning"></li></section>
      <section id="b" data-help-topic><li id="fees" data-help-item data-text="fees and receipts"></li></section>`
    setupHelpSearch()
    const input = document.querySelector('input')!
    fireEvent.input(input, { target: { value: 'Fees  receipts' } })
    expect(document.getElementById('a')!.hidden).toBe(true)
    expect(document.getElementById('fees')!.hidden).toBe(false)
    expect(
      document.querySelector<HTMLElement>('[data-help-empty]')!.hidden
    ).toBe(true)

    fireEvent.input(input, { target: { value: 'nothing like this' } })
    expect(document.getElementById('b')!.hidden).toBe(true)
    expect(
      document.querySelector<HTMLElement>('[data-help-empty]')!.hidden
    ).toBe(false)

    fireEvent.input(input, { target: { value: '' } })
    expect(document.getElementById('a')!.hidden).toBe(false)
    expect(document.getElementById('b')!.hidden).toBe(false)
  })
})
