import React, { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from '@tanstack/react-router'
import { ArrowRight, ChevronRight, Laptop, Moon, Sun, User } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { get } from '@/lib/api'
import { useArea } from '@/context/area-provider'
import { useSearch } from '@/context/search-provider'
import { useTheme } from '@/context/theme-provider'
import {
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandSeparator,
} from '@/components/ui/command'
import { useAreaNav } from './layout/data/use-area-nav'
import { ScrollArea } from './ui/scroll-area'

interface SearchGroup {
  group: string
  items: { id: string; title: string; subtitle: string | null; url: string }[]
}

function useDebounced(value: string, ms = 250): string {
  const [debounced, setDebounced] = useState(value)
  useEffect(() => {
    const id = setTimeout(() => setDebounced(value), ms)
    return () => clearTimeout(id)
  }, [value, ms])
  return debounced
}

/** Ctrl+K / Cmd+K: pages, school search results (people, later students…) and theme. */
export function CommandMenu() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { setTheme } = useTheme()
  const { open, setOpen } = useSearch()
  const groups = useAreaNav()
  // People search belongs to a school; Super Admin has no school open.
  const area = useArea()
  const [query, setQuery] = useState('')
  const term = useDebounced(query.trim())

  const results = useQuery({
    queryKey: ['search', term],
    queryFn: () =>
      get<{ data: SearchGroup[] }>(`/search?q=${encodeURIComponent(term)}`),
    enabled: open && area === 'school' && term.length >= 2,
  })

  const runCommand = React.useCallback(
    (command: () => unknown) => {
      setOpen(false)
      setQuery('')
      command()
    },
    [setOpen]
  )

  return (
    <CommandDialog
      modal
      open={open}
      onOpenChange={setOpen}
      title={t('nav.search')}
      description={t('search.placeholder')}
    >
      <CommandInput
        placeholder={t('search.placeholder')}
        value={query}
        onValueChange={setQuery}
      />
      <CommandList>
        <ScrollArea type='hover' className='h-72 pe-1'>
          <CommandEmpty>{t('ui.noResults')}</CommandEmpty>
          {results.data?.data.map((group) => (
            <CommandGroup
              key={group.group}
              heading={t(`search.groups.${group.group}`, {
                defaultValue: group.group,
              })}
            >
              {group.items.map((item) => (
                <CommandItem
                  key={item.id}
                  value={`${item.title} ${item.subtitle ?? ''} ${item.id}`}
                  onSelect={() => runCommand(() => navigate({ to: item.url }))}
                >
                  <User className='text-muted-foreground' />
                  <span>{item.title}</span>
                  {item.subtitle && (
                    <span className='text-xs text-muted-foreground'>
                      {item.subtitle}
                    </span>
                  )}
                </CommandItem>
              ))}
            </CommandGroup>
          ))}
          {groups.map((group) => (
            <CommandGroup key={group.title} heading={group.title}>
              {group.items.map((navItem, i) => {
                if (navItem.url)
                  return (
                    <CommandItem
                      key={`${navItem.url}-${i}`}
                      value={navItem.title}
                      onSelect={() =>
                        runCommand(() => navigate({ to: navItem.url }))
                      }
                    >
                      <div className='flex size-4 items-center justify-center'>
                        <ArrowRight className='size-2 text-muted-foreground/80' />
                      </div>
                      {navItem.title}
                    </CommandItem>
                  )

                return navItem.items?.map((subItem, j) => (
                  <CommandItem
                    key={`${navItem.title}-${subItem.url}-${j}`}
                    value={`${navItem.title}-${subItem.url}`}
                    onSelect={() =>
                      runCommand(() => navigate({ to: subItem.url }))
                    }
                  >
                    <div className='flex size-4 items-center justify-center'>
                      <ArrowRight className='size-2 text-muted-foreground/80' />
                    </div>
                    {navItem.title} <ChevronRight /> {subItem.title}
                  </CommandItem>
                ))
              })}
            </CommandGroup>
          ))}
          <CommandSeparator />
          <CommandGroup heading={t('ui.config.theme')}>
            <CommandItem onSelect={() => runCommand(() => setTheme('light'))}>
              <Sun /> <span>{t('ui.theme.light')}</span>
            </CommandItem>
            <CommandItem onSelect={() => runCommand(() => setTheme('dark'))}>
              <Moon className='scale-90' />
              <span>{t('ui.theme.dark')}</span>
            </CommandItem>
            <CommandItem onSelect={() => runCommand(() => setTheme('system'))}>
              <Laptop />
              <span>{t('ui.theme.system')}</span>
            </CommandItem>
          </CommandGroup>
        </ScrollArea>
      </CommandList>
    </CommandDialog>
  )
}
