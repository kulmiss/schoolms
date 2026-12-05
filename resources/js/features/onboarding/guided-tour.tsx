import {
  useCallback,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
  type CSSProperties,
} from 'react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import { Button } from '@/components/ui/button'
import { TOUR_EVENT, useSaveOnboarding } from './onboarding-api'
import { useTourSteps } from './tour-steps'

/** Where the highlighted place is on screen, if it is visible (the menu may be closed on phones). */
function placeOf(selector: string): DOMRect | null {
  const el = document.querySelector(selector)
  if (!el) return null
  const box = el.getBoundingClientRect()
  return box.width > 0 && box.height > 0 ? box : null
}

/**
 * The guided tour (brief §3): a few cards that point at the person's own menu. Opened from
 * "Getting started" or the person's menu; closing or finishing it ticks the step.
 */
export function GuidedTour() {
  const { t } = useTranslation()
  const area = useArea()
  const me = useMe()
  const steps = useTourSteps()
  const { mutate: saveOnboarding } = useSaveOnboarding()
  const [index, setIndex] = useState<number | null>(null)
  const [box, setBox] = useState<DOMRect | null>(null)
  const next = useRef<HTMLButtonElement>(null)
  const step = index === null ? null : (steps[index] ?? null)

  useEffect(() => {
    const open = () => setIndex(0)
    window.addEventListener(TOUR_EVENT, open)
    return () => window.removeEventListener(TOUR_EVENT, open)
  }, [])

  const close = useCallback(() => {
    setIndex(null)
    saveOnboarding({ done: 'tour' })
  }, [saveOnboarding])

  // Follow the highlighted place when the page scrolls or the window changes size.
  const selector = step?.selector ?? null
  useLayoutEffect(() => {
    if (!selector) return
    const update = () => setBox(placeOf(selector))
    update()
    window.addEventListener('resize', update)
    window.addEventListener('scroll', update, true)
    return () => {
      window.removeEventListener('resize', update)
      window.removeEventListener('scroll', update, true)
    }
  }, [selector])

  // The steps list is made again on every render: follow the step number, not the object.
  useEffect(() => {
    if (index !== null) next.current?.focus()
  }, [index])

  useEffect(() => {
    if (index === null) return
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') close()
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [index, close])

  if (!step || index === null || area !== 'school' || me?.school == null) {
    return null
  }

  const last = index === steps.length - 1
  const card = cardPlace(box)

  return (
    <div className='fixed inset-0 z-[60]'>
      {box ? (
        <div
          aria-hidden
          className='pointer-events-none fixed rounded-lg ring-4 ring-primary transition-all motion-reduce:transition-none'
          style={{
            top: box.top - 4,
            left: box.left - 4,
            width: box.width + 8,
            height: box.height + 8,
            boxShadow: '0 0 0 9999px rgb(0 0 0 / 0.5)',
          }}
        />
      ) : (
        <div aria-hidden className='fixed inset-0 bg-black/50' />
      )}
      <div
        role='dialog'
        aria-modal='true'
        aria-labelledby='tour-title'
        aria-describedby='tour-text'
        className='fixed w-[min(22rem,calc(100vw-2rem))] rounded-xl border bg-popover p-4 text-popover-foreground shadow-xl'
        style={card}
      >
        <p className='text-xs text-muted-foreground'>
          {t('tour.count', { n: index + 1, total: steps.length })}
        </p>
        <h2 id='tour-title' className='mt-1 font-semibold'>
          {step.title}
        </h2>
        <p id='tour-text' className='mt-1 text-sm text-muted-foreground'>
          {t(`tour.text.${step.key}`, { defaultValue: t('tour.text.other') })}
          {!box && step.key !== 'help' && ` ${t('tour.openMenu')}`}
        </p>
        <div className='mt-4 flex items-center justify-between gap-2'>
          <Button variant='ghost' size='sm' onClick={close}>
            {t('tour.skip')}
          </Button>
          <div className='flex gap-2'>
            {index > 0 && (
              <Button
                variant='outline'
                size='sm'
                onClick={() => setIndex(index - 1)}
              >
                {t('tour.back')}
              </Button>
            )}
            <Button
              ref={next}
              size='sm'
              onClick={() => (last ? close() : setIndex(index + 1))}
            >
              {last ? t('tour.finish') : t('tour.next')}
            </Button>
          </div>
        </div>
      </div>
    </div>
  )
}

/** Beside the highlighted place when there is room, otherwise in the middle of the screen. */
function cardPlace(box: DOMRect | null): CSSProperties {
  const width = Math.min(352, window.innerWidth - 32)
  if (box && box.right + 16 + width <= window.innerWidth) {
    const top = Math.min(Math.max(16, box.top - 8), window.innerHeight - 220)
    return { top, left: box.right + 16 }
  }
  return { top: '50%', left: '50%', transform: 'translate(-50%, -50%)' }
}
