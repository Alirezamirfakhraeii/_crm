/** فیلدهای کوچک مشترک فرم‌های مشتریان؛ از نمایش خطای اعتبارسنجی Laravel پشتیبانی می‌کنند. */
import type { ReactNode } from 'react';
import type { Choice } from '@/types/customers';

export const selectClass = 'min-h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring';
export const textareaClass = 'min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring';

export function Field({ label, children }: { label: string; children: ReactNode }) {
    return <label className="flex min-w-0 flex-col gap-1.5 text-sm"><span className="font-medium">{label}</span>{children}</label>;
}
export function ChoiceSelect({ value, onChange, options, empty = 'انتخاب نشده' }: { value: string; onChange: (value: string) => void; options: Choice[]; empty?: string }) {
    return <select className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
        <option value="">{empty}</option>{options.map((option) => <option key={option.id} value={String(option.id)}>{option.name}</option>)}
    </select>;
}
export function FormErrors({ errors }: { errors: object }) {
    const messages = Object.values(errors).filter(Boolean);
    return messages.length ? <div role="alert" className="rounded-md border border-red-200 bg-red-50 p-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">{messages.map((error, i) => <p key={i}>{String(error)}</p>)}</div> : null;
}
