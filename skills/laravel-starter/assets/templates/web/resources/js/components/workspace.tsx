import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

export type Page<T> = { data: T[]; prev_page_url: string|null; next_page_url: string|null; total: number };

export function Pages({ page }: { page: Page<unknown> }) {
    return <nav className="flex justify-between gap-6 text-sm font-medium">
        {page.prev_page_url && <Link href={page.prev_page_url}>Previous</Link>}
        {page.next_page_url && <Link href={page.next_page_url}>Next</Link>}
    </nav>;
}

export function Panel({ title, children }: {title:string; children:ReactNode}) {
    return <Card className="min-w-0 shadow-none"><CardHeader><CardTitle>{title}</CardTitle></CardHeader>
        <CardContent className="space-y-4">{children}</CardContent></Card>;
}
