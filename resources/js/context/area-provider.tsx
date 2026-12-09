import { createContext, useContext } from 'react'

/** Which part of the app is open: a school portal or Super Admin. */
export type Area = 'school' | 'admin'

const AreaContext = createContext<Area>('school')

export function AreaProvider({
  area,
  children,
}: {
  area: Area
  children: React.ReactNode
}) {
  return <AreaContext value={area}>{children}</AreaContext>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useArea(): Area {
  return useContext(AreaContext)
}
