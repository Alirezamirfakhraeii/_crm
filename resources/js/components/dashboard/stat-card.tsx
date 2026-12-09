import type { LucideIcon } from 'lucide-react';

export function StatCard({
    title,
    value,
    detail,
    icon: Icon,
}: {
    title: string;
    value: string;
    detail: string;
    icon: LucideIcon;
}) {
    return (
        <article className="rounded-xl border bg-card p-5 shadow-sm">
            <div className="flex items-center justify-between gap-2">
                <span className="text-sm text-muted-foreground">{title}</span>
                <span className="rounded-lg bg-asa-light p-2.5 text-asa-primary">
                    <Icon className="size-5" />
                </span>
            </div>
            <p className="mt-4 text-2xl font-bold tabular-nums">{value}</p>
            <p className="mt-2 text-xs text-muted-foreground">{detail}</p>
        </article>
    );
}
