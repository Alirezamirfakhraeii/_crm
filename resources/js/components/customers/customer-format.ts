/** قالب‌بندی بدون تبدیل پول به Number؛ برای جلوگیری از خطای دقت در مبالغ هلو. */
export const numberFa = new Intl.NumberFormat('fa-IR');
export const dateFa = (value: string | null | undefined) =>
    value ? new Date(value).toLocaleString('fa-IR', { timeZone: 'Asia/Tehran', dateStyle: 'medium', timeStyle: 'medium' }) : '—';

const digits = (value: string) => value.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]);
export function moneyFa(value: string | null | undefined, unit: string) {
    if (value === null || value === undefined) return '—';
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(value);
    if (!match) return '—';
    const tail = (match[3] ?? '').replace(/0+$/, '');
    return (match[1] ? '−' : '') + digits(match[2].replace(/\B(?=(\d{3})+(?!\d))/g, '٬')) + (tail ? '٫' + digits(tail) : '') + ' ' + unit;
}
export const operationLabels: Record<string, string> = {
    queued: 'در انتظار Worker', running: 'در حال همگام‌سازی', succeeded: 'موفق', failed: 'ناموفق',
};
