import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { get, post } from '@/lib/api'

export type OnboardingStep = { key: string; link: string | null; done: boolean }
export type Onboarding = {
  steps: OnboardingStep[]
  hidden: boolean
  tour_seen: boolean
}

export const onboardingKey = ['onboarding'] as const

export function useOnboarding(enabled = true) {
  return useQuery({
    queryKey: onboardingKey,
    queryFn: () => get<Onboarding>('/onboarding'),
    enabled,
    staleTime: 60_000,
    // Never let a strange answer break the page the list sits on: then there is simply no list.
    select: (data): Onboarding | undefined =>
      Array.isArray(data?.steps) ? data : undefined,
  })
}

export function useSaveOnboarding() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (body: { done?: 'tour' | 'install'; hidden?: boolean }) =>
      post<Onboarding>('/onboarding', body),
    onSuccess: (data) => client.setQueryData(onboardingKey, data),
  })
}

/** Opens the guided tour from anywhere (the person's menu, the checklist). */
export const TOUR_EVENT = 'schoolms:tour'
export function startTour() {
  window.dispatchEvent(new Event(TOUR_EVENT))
}

/** Shows the "Getting started" list again after it was hidden. */
export const CHECKLIST_EVENT = 'schoolms:checklist'

/** The app runs as an installed app (home screen), so the install step is done. */
export function runsInstalled(): boolean {
  try {
    return (
      window.matchMedia('(display-mode: standalone)').matches ||
      (navigator as Navigator & { standalone?: boolean }).standalone === true
    )
  } catch {
    return false
  }
}
