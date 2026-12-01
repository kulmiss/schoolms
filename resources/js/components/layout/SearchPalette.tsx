import { useQuery } from '@tanstack/react-query';
import { Command } from 'cmdk';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { get } from '@/lib/api';

interface Group {
    group: string;
    items: { id: string; title: string; subtitle: string | null; url: string }[];
}

function useDebounced(value: string, ms = 250): string {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = setTimeout(() => setDebounced(value), ms);
        return () => clearTimeout(id);
    }, [value, ms]);
    return debounced;
}

/** Global search dialog (opened with Ctrl+K / Cmd+K by AppShell). */
export function SearchPalette({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [query, setQuery] = useState('');
    const debounced = useDebounced(query.trim());

    const results = useQuery({
        queryKey: ['search', debounced],
        queryFn: () => get<{ data: Group[] }>(`/search?q=${encodeURIComponent(debounced)}`),
        enabled: open && debounced.length >= 2,
    });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent aria-describedby={undefined}>
                <DialogTitle className="sr-only">{t('nav.search')}</DialogTitle>
                <Command shouldFilter={false} className="flex flex-col">
                    <div className="flex items-center gap-2 border-b px-3">
                        <Search className="size-4 text-muted-foreground" aria-hidden />
                        <Command.Input
                            value={query}
                            onValueChange={setQuery}
                            placeholder={t('search.placeholder')}
                            className="h-12 w-full bg-transparent text-base outline-none placeholder:text-muted-foreground"
                        />
                    </div>
                    <Command.List className="max-h-80 overflow-y-auto p-2">
                        {debounced.length >= 2 && !results.isFetching && (results.data?.data.length ?? 0) === 0 ? (
                            <Command.Empty className="p-4 text-center text-sm text-muted-foreground">
                                {t('search.empty')}
                            </Command.Empty>
                        ) : null}
                        {results.data?.data.map((group) => (
                            <Command.Group
                                key={group.group}
                                heading={t(`search.groups.${group.group}`, { defaultValue: group.group })}
                                className="text-xs text-muted-foreground [&_[cmdk-group-heading]]:px-2 [&_[cmdk-group-heading]]:py-1.5"
                            >
                                {group.items.map((item) => (
                                    <Command.Item
                                        key={item.id}
                                        value={item.id}
                                        onSelect={() => {
                                            onOpenChange(false);
                                            navigate(item.url);
                                        }}
                                        className="flex cursor-pointer flex-col rounded-md px-2 py-2 text-sm text-foreground data-[selected=true]:bg-muted"
                                    >
                                        <span>{item.title}</span>
                                        {item.subtitle ? (
                                            <span className="text-xs text-muted-foreground">{item.subtitle}</span>
                                        ) : null}
                                    </Command.Item>
                                ))}
                            </Command.Group>
                        ))}
                    </Command.List>
                </Command>
            </DialogContent>
        </Dialog>
    );
}
