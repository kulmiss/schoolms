/**
 * The landing page's small script (no inline scripts, so a strict CSP works):
 * role tabs, the pricing period/region switch and the gentle reveal on scroll.
 */

type Prices = Record<string, Record<string, number | null>>
type PlanData = { prices: Prices; packs: Prices }

const PER: Record<string, string> = {
  monthly: '/ month',
  term: '/ term',
  yearly: '/ year',
}

/** US cents → "$25" or "$262.20". */
export function usd(cents: number): string {
  const whole = cents % 100 === 0
  return (
    '$' +
    (cents / 100).toLocaleString('en-US', {
      minimumFractionDigits: whole ? 0 : 2,
      maximumFractionDigits: whole ? 0 : 2,
    })
  )
}

export function setupTabs(root: ParentNode = document): void {
  root.querySelectorAll<HTMLElement>('[data-tabs]').forEach((box) => {
    const tabs = Array.from(box.querySelectorAll<HTMLElement>('[role="tab"]'))
    const select = (tab: HTMLElement, focus: boolean) => {
      tabs.forEach((t) => {
        const on = t === tab
        t.setAttribute('aria-selected', on ? 'true' : 'false')
        t.tabIndex = on ? 0 : -1
        const panel = document.getElementById(
          t.getAttribute('aria-controls') ?? ''
        )
        if (panel) panel.hidden = !on
      })
      if (focus) tab.focus()
    }
    tabs.forEach((tab, i) => {
      tab.addEventListener('click', () => select(tab, false))
      tab.addEventListener('keydown', (e) => {
        const next =
          e.key === 'ArrowRight'
            ? tabs[(i + 1) % tabs.length]
            : e.key === 'ArrowLeft'
              ? tabs[(i - 1 + tabs.length) % tabs.length]
              : e.key === 'Home'
                ? tabs[0]
                : e.key === 'End'
                  ? tabs[tabs.length - 1]
                  : null
        if (next) {
          e.preventDefault()
          select(next, true)
        }
      })
    })
  })
}

export function setupPricing(root: ParentNode = document): void {
  const box = root.querySelector<HTMLElement>('[data-pricing]')
  if (!box) return
  let region = box.dataset.region ?? 'C'
  let period = 'monthly'
  const buttons = Array.from(box.querySelectorAll<HTMLElement>('[data-period]'))

  const render = () => {
    buttons.forEach((b) =>
      b.setAttribute(
        'aria-checked',
        b.dataset.period === period ? 'true' : 'false'
      )
    )
    box.querySelectorAll<HTMLElement>('[data-plan]').forEach((card) => {
      const data = JSON.parse(card.dataset.plan ?? '{}') as PlanData
      const price = data.prices?.[region]?.[period] ?? null
      const priceEl = card.querySelector('[data-price]')
      const perEl = card.querySelector('[data-per]')
      if (priceEl && perEl) {
        const free = price === null || price === 0
        priceEl.textContent = free ? '$0' : usd(price)
        perEl.textContent = free ? 'free forever' : (PER[period] ?? '')
      }
      const pack = data.packs?.[region]?.[period] ?? null
      const packEl = card.querySelector<HTMLElement>('[data-pack]')
      if (packEl) {
        packEl.hidden = pack === null
        const packPrice = packEl.querySelector('[data-pack-price]')
        const packPer = packEl.querySelector('[data-pack-per]')
        if (pack !== null && packPrice && packPer) {
          packPrice.textContent = usd(pack)
          packPer.textContent = PER[period] ?? ''
        }
      }
    })
  }

  buttons.forEach((b, i) => {
    b.addEventListener('click', () => {
      period = b.dataset.period ?? 'monthly'
      render()
    })
    b.addEventListener('keydown', (e) => {
      const step =
        e.key === 'ArrowRight' || e.key === 'ArrowDown'
          ? 1
          : e.key === 'ArrowLeft' || e.key === 'ArrowUp'
            ? -1
            : 0
      if (step !== 0) {
        e.preventDefault()
        const next = buttons[(i + step + buttons.length) % buttons.length]
        if (!next) return
        period = next.dataset.period ?? 'monthly'
        render()
        next.focus()
      }
    })
  })
  box
    .querySelector<HTMLSelectElement>('[data-region-select]')
    ?.addEventListener('change', (e) => {
      region = (e.target as HTMLSelectElement).value
      render()
    })
}

export function setupReveal(root: ParentNode = document): void {
  if (
    !('IntersectionObserver' in window) ||
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  ) {
    return
  }
  const seen = new WeakSet<Element>()
  const observer = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.remove('pending')
        observer.unobserve(entry.target)
      } else if (!seen.has(entry.target)) {
        // Only what starts below the screen is hidden, so nothing on screen ever blinks.
        entry.target.classList.add('pending')
      }
      seen.add(entry.target)
    })
  })
  root.querySelectorAll('.reveal').forEach((el) => observer.observe(el))
}

/** The help centre's search box: hides articles (and empty topics) that do not match. */
export function setupHelpSearch(root: ParentNode = document): void {
  const input = root.querySelector<HTMLInputElement>('[data-help-search]')
  if (!input) return
  const empty = root.querySelector<HTMLElement>('[data-help-empty]')
  input.addEventListener('input', () => {
    const words = input.value.toLowerCase().split(/\s+/).filter(Boolean)
    let shown = 0
    root.querySelectorAll<HTMLElement>('[data-help-topic]').forEach((topic) => {
      let inTopic = 0
      topic
        .querySelectorAll<HTMLElement>('[data-help-item]')
        .forEach((item) => {
          const text = item.dataset.text ?? ''
          const match = words.every((w) => text.includes(w))
          item.hidden = !match
          if (match) inTopic++
        })
      topic.hidden = inTopic === 0
      shown += inTopic
    })
    if (empty) empty.hidden = shown > 0
  })
}

if (
  typeof document !== 'undefined' &&
  document.querySelector('[data-landing]')
) {
  setupHelpSearch()
  setupTabs()
  setupPricing()
  setupReveal()
}
