import { Outlet } from '@tanstack/react-router'
import { useBackgroundSync } from '@/lib/background-sync'
import { getCookie } from '@/lib/cookies'
import { cn } from '@/lib/utils'
import { type Area, AreaProvider } from '@/context/area-provider'
import { LayoutProvider } from '@/context/layout-provider'
import { SearchProvider } from '@/context/search-provider'
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar'
import { AppSidebar } from '@/components/layout/app-sidebar'
import { LiveDemoBanner } from '@/components/layout/live-demo-banner'
import { MaintenanceBanner } from '@/components/layout/maintenance-banner'
import { SchoolStatusBanner } from '@/components/layout/school-status-banner'
import { ViewAsBanner } from '@/components/layout/view-as-banner'
import { SkipToMain } from '@/components/skip-to-main'
import { GuidedTour } from '@/features/onboarding/guided-tour'

type AuthenticatedLayoutProps = {
  children?: React.ReactNode
  /** Which menu the layout shows: the school portal (default) or Super Admin. */
  area?: Area
}

export function AuthenticatedLayout({
  children,
  area = 'school',
}: AuthenticatedLayoutProps) {
  const defaultOpen = getCookie('sidebar_state') !== 'false'
  // Sends work saved on this device while offline (modules register it in boot.ts).
  useBackgroundSync()
  return (
    <AreaProvider area={area}>
      <SearchProvider>
        <LayoutProvider>
          <SidebarProvider defaultOpen={defaultOpen}>
            <SkipToMain />
            <AppSidebar />
            <SidebarInset
              className={cn(
                // Set content container, so we can use container queries
                '@container/content',

                // If layout is fixed, set the height
                // to 100svh to prevent overflow
                'has-data-[layout=fixed]:h-svh',

                // If layout is fixed and sidebar is inset,
                // set the height to 100svh - spacing (total margins) to prevent overflow
                'peer-data-[variant=inset]:has-data-[layout=fixed]:h-[calc(100svh-(var(--spacing)*4))]'
              )}
            >
              <ViewAsBanner />
              <LiveDemoBanner />
              {area === 'school' && <SchoolStatusBanner />}
              {area === 'school' && <MaintenanceBanner />}
              {children ?? <Outlet />}
              <GuidedTour />
            </SidebarInset>
          </SidebarProvider>
        </LayoutProvider>
      </SearchProvider>
    </AreaProvider>
  )
}
