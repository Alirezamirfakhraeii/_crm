/**
 * پرونده مشتری: پروفایل فقط خواندنی هلو، اطلاعات فروش اختصاصی CRM، مخاطبان، یادداشت و پیگیری.
 * فرم‌ها به CustomerController ارسال می‌شوند و هیچ فرم مستقیمی به سرویس خارجی وجود ندارد.
 */
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, CalendarClock, ContactRound, Database, MessageSquare, Tag, Wallet } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ChoiceSelect, Field, FormErrors, selectClass, textareaClass } from '@/components/customers/customer-fields';
import { dateFa, moneyFa } from '@/components/customers/customer-format';
import type { CustomerDetailProps, Followup } from '@/types/customers';

function Section({ title, icon, children }: { title: string; icon?: ReactNode; children: ReactNode }) {
    return <section className="min-w-0 rounded-xl border bg-card p-4"><h2 className="mb-4 flex items-center gap-2 font-semibold">{icon}{title}</h2>{children}</section>;
}
function Detail({ label, value, ltr = false }: { label: string; value: ReactNode; ltr?: boolean }) {
    return <div className="min-w-0"><dt className="text-xs text-muted-foreground">{label}</dt><dd dir={ltr?'ltr':'rtl'} className="mt-1 break-words text-right text-sm font-medium">{value || '—'}</dd></div>;
}
const boolFa = (value: boolean | null) => value === null ? 'نامشخص' : value ? 'بله' : 'خیر';
const entityFa: Record<string, string> = { unknown:'نامشخص',individual:'حقیقی',legal:'حقوقی' };

function FollowupCard({ row, url }: { row: Followup; url: string }) {
    const form = useForm({result:''});
    return <div className="rounded-lg border p-3">
        <div className="flex flex-wrap justify-between gap-2"><p className="font-medium">{row.subject}</p><span className={row.completed_at?'text-xs text-emerald-600':row.overdue?'text-xs text-red-600':'text-xs text-muted-foreground'}>{row.completed_at?'انجام شد':row.overdue?'عقب‌افتاده':'در انتظار انجام'}</span></div>
        <p className="mt-1 text-xs text-muted-foreground">{dateFa(row.due_at)} · {row.owner ?? 'بدون مسئول'}</p>
        {row.completed_at ? <div className="mt-2 whitespace-pre-wrap break-words text-sm">{row.result}</div> :
            <form className="mt-3 flex flex-wrap gap-2" onSubmit={(e)=>{e.preventDefault();form.patch(url+'/followups/'+row.id,{preserveScroll:true,onSuccess:()=>form.reset()});}}>
                <Input className="min-w-40 flex-1" required maxLength={4000} placeholder="نتیجه پیگیری" value={form.data.result} onChange={(e)=>form.setData('result',e.target.value)}/>
                <Button type="submit" size="sm" disabled={form.processing}>انجام شد</Button><FormErrors errors={form.errors}/>
            </form>}
    </div>;
}

export default function CustomerShow({customer:c,options,tag_ids,contacts,addresses,notes,followups,financial,money_unit}:CustomerDetailProps) {
    const url='/customers/'+c.uuid;
    const crm=useForm({display_name:c.display_name,lifecycle_status:c.lifecycle_status,customer_type_id:String(c.customer_type_id ?? ''),
        acquisition_source_id:String(c.acquisition_source_id ?? ''),assigned_user_id:String(c.assigned_user_id ?? ''),tag_ids});
    const classification=useForm({kind:'types',name:''});
    const note=useForm({content:''});
    const contact=useForm({type:'mobile',value:''});
    const address=useForm({title:'',province:'',city:'',address:'',postal_code:''});
    const followup=useForm({subject:'',due_at:'',assigned_user_id:String(c.assigned_user_id ?? '')});
    const saveCrm=(e:FormEvent)=>{e.preventDefault();crm.patch(url,{preserveScroll:true});};
    const toggleTag=(id:number)=>crm.setData('tag_ids',crm.data.tag_ids.includes(id)?crm.data.tag_ids.filter((x)=>x!==id):[...crm.data.tag_ids,id]);
    return <>
        <Head title={c.display_name}/>
        <main dir="rtl" className="flex min-w-0 flex-col gap-5 p-4 md:p-6">
            <header className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex items-center gap-3"><Button asChild variant="outline" size="icon"><Link href="/customers" aria-label="بازگشت"><ArrowRight className="size-4"/></Link></Button>
                    <div><h1 className="text-2xl font-bold">{c.display_name}</h1><p className="mt-1 text-xs text-muted-foreground"><span dir="ltr">{c.external_code ?? c.customer_code}</span> · {c.external_id?'طرف حساب هلو':'سرنخ CRM'} · {c.assigned_name ?? 'بدون مسئول'}</p></div>
                </div>
                {c.is_blacklisted===true && <span className="rounded-lg bg-red-100 px-3 py-2 text-sm font-semibold text-red-700 dark:bg-red-950 dark:text-red-300">طرف حساب در لیست سیاه هلو</span>}
            </header>
            {financial && c.external_id && <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['مانده حساب',c.balance],['سقف اعتبار',c.credit],['اسناد در جریان وصول',c.floating_cheques],['اسناد با احتساب وصول‌نشده',c.uncashed_cheques],
                ].map(([label,value])=><div key={label} className="rounded-xl border bg-card p-4"><p className="flex items-center gap-1 text-xs text-muted-foreground"><Wallet className="size-4"/>{label}</p><p className="mt-2 break-words text-lg font-semibold">{moneyFa(value,money_unit)}</p></div>)}
                <p className="col-span-2 text-xs text-muted-foreground lg:col-span-4">مقادیر آخرین دریافت از هلو؛ علامت مانده همان علامت منبع است. نوع مانده هلو: {c.balance_type ?? '—'} · {dateFa(c.last_synced_at)}</p>
            </div>}
            <div className="grid gap-4 xl:grid-cols-[1fr_1fr]">
                <Section title="پرونده فروش CRM" icon={<ContactRound className="size-5 text-muted-foreground"/>}>
                    <form className="space-y-4" onSubmit={saveCrm}>
                        <Field label="نام نمایشی CRM"><Input required maxLength={250} value={crm.data.display_name} onChange={(e)=>crm.setData('display_name',e.target.value)}/></Field>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="مرحله ارتباط"><select className={selectClass} value={crm.data.lifecycle_status} onChange={(e)=>crm.setData('lifecycle_status',e.target.value)}>{options.lifecycles.map((o)=><option key={o.value} value={o.value}>{o.name}</option>)}</select></Field>
                            <Field label="دسته مشتری"><ChoiceSelect options={options.types} value={crm.data.customer_type_id} onChange={(value)=>crm.setData('customer_type_id',value)}/></Field>
                            <Field label="مسئول فروش"><ChoiceSelect options={options.users} value={crm.data.assigned_user_id} onChange={(value)=>crm.setData('assigned_user_id',value)}/></Field>
                            <Field label="کانال جذب"><ChoiceSelect options={options.sources} value={crm.data.acquisition_source_id} onChange={(value)=>crm.setData('acquisition_source_id',value)}/></Field>
                        </div>
                        <div><h3 className="mb-2 flex items-center gap-2 text-sm font-medium"><Tag className="size-4"/> برچسب مشتری</h3><div className="flex flex-wrap gap-2">{options.tags.map((tag)=><button type="button" key={tag.id} aria-pressed={crm.data.tag_ids.includes(tag.id)} onClick={()=>toggleTag(tag.id)} className={`rounded-full border px-3 py-1 text-xs ${crm.data.tag_ids.includes(tag.id)?'border-[#00518C] bg-[#00518C] text-white':'bg-background'}`}>{tag.name}</button>)}{!options.tags.length && <p className="text-xs text-muted-foreground">هنوز برچسبی تعریف نشده است.</p>}</div></div>
                        <FormErrors errors={crm.errors}/><Button type="submit" disabled={crm.processing}>ذخیره پرونده CRM</Button>{crm.recentlySuccessful && <span className="ms-2 text-xs text-emerald-600">ذخیره شد</span>}
                    </form>
                    <form className="mt-5 space-y-2 border-t pt-4" onSubmit={(e)=>{e.preventDefault();classification.post('/customers/classification/'+classification.data.kind,{preserveScroll:true,onSuccess:()=>classification.reset('name')});}}>
                        <p className="text-sm font-medium">تعریف دسته، منبع یا برچسب جدید</p>
                        <div className="flex flex-wrap gap-2">
                            <select className={selectClass+' max-w-36'} value={classification.data.kind} onChange={(e)=>classification.setData('kind',e.target.value)}><option value="types">دسته</option><option value="sources">کانال جذب</option><option value="tags">برچسب</option></select>
                            <Input className="min-w-36 flex-1" required maxLength={100} placeholder="نام" value={classification.data.name} onChange={(e)=>classification.setData('name',e.target.value)}/>
                            <Button size="sm" type="submit" variant="outline" disabled={classification.processing}>افزودن</Button>
                        </div><FormErrors errors={classification.errors}/>
                    </form>
                </Section>
                <Section title="اطلاعات ثبت‌شده در هلو" icon={<Database className="size-5 text-muted-foreground"/>}>
                    {!c.external_id ? <p className="text-sm text-muted-foreground">این پرونده هویت متصل به هلو ندارد. اطلاعات ERP ساختگی نمایش داده نمی‌شود.</p>:<>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Detail label="نام هلو" value={c.holoo_name}/><Detail label="کد طرف حساب" value={c.external_code} ltr/>
                            <Detail label="ماهیت" value={entityFa[c.holoo_entity_type ?? 'unknown']}/><Detail label="شغل" value={c.job}/>
                            <Detail label="موبایل" value={c.mobile} ltr/><Detail label="تلفن" value={c.phone} ltr/>
                            <Detail label="ایمیل" value={c.email} ltr/><Detail label="فکس" value={c.fax} ltr/>
                            <Detail label="استان / شهر" value={[c.province,c.city].filter(Boolean).join(' / ')}/><Detail label="منطقه" value={c.district}/>
                            <Detail label="کدپستی" value={c.postal_code} ltr/><Detail label="تیپ قیمت (کد هلو)" value={c.price_type}/>
                            <Detail label="خریدار" value={boolFa(c.is_purchaser)}/><Detail label="فروشنده" value={boolFa(c.is_seller)}/>
                            <Detail label="لیست سیاه" value={boolFa(c.is_blacklisted)}/><Detail label="آخرین دریافت" value={dateFa(c.last_synced_at)}/>
                            <div className="sm:col-span-2"><Detail label="آدرس" value={c.address}/></div>
                        </dl>
                        <p className="mt-4 border-t pt-3 text-xs text-muted-foreground">فقط خواندنی؛ برای اصلاح اطلاعات رسمی به هلو مراجعه کنید. مخاطب یا آدرس تکمیلی در CRM جدا ذخیره می‌شود.</p>
                    </>}
                </Section>
            </div>
            <div className="grid gap-4 xl:grid-cols-2">
                <Section title="مخاطبان تکمیلی CRM">
                    <div className="mb-3 space-y-2">{contacts.map((r)=><div key={r.id} className="flex items-center justify-between gap-2 rounded border p-2 text-sm"><span>{({mobile:'موبایل',phone:'تلفن',email:'ایمیل',whatsapp:'واتساپ',telegram:'تلگرام',fax:'فکس',other:'سایر'} as Record<string,string>)[r.type] ?? r.type}</span><span dir="ltr" className="break-all">{r.value}</span></div>)}{!contacts.length&&<p className="text-xs text-muted-foreground">مخاطب تکمیلی وجود ندارد.</p>}</div>
                    <form className="flex flex-wrap gap-2" onSubmit={(e)=>{e.preventDefault();contact.post(url+'/contacts',{preserveScroll:true,onSuccess:()=>contact.reset('value')});}}>
                        <select className={selectClass+' max-w-36'} value={contact.data.type} onChange={(e)=>contact.setData('type',e.target.value)}>{[['mobile','موبایل'],['phone','تلفن'],['email','ایمیل'],['whatsapp','واتساپ'],['telegram','تلگرام'],['other','سایر']].map(([key,name])=><option key={key} value={key}>{name}</option>)}</select>
                        <Input required dir="ltr" className="min-w-32 flex-1" placeholder="شماره یا شناسه" value={contact.data.value} onChange={(e)=>contact.setData('value',e.target.value)}/>
                        <Button variant="outline" type="submit" disabled={contact.processing}>افزودن</Button><FormErrors errors={contact.errors}/>
                    </form>
                </Section>
                <Section title="آدرس‌های تکمیلی CRM">
                    <div className="mb-3 space-y-2">{addresses.map((a)=><div key={a.id} className="rounded border p-2 text-sm"><p className="font-medium">{a.title ?? 'آدرس'}</p><p className="break-words">{[a.province,a.city,a.address].filter(Boolean).join('، ')}</p><p className="text-xs text-muted-foreground">{a.postal_code}</p></div>)}{!addresses.length&&<p className="text-xs text-muted-foreground">آدرس تکمیلی وجود ندارد.</p>}</div>
                    <form className="grid gap-2 sm:grid-cols-2" onSubmit={(e)=>{e.preventDefault();address.post(url+'/addresses',{preserveScroll:true,onSuccess:()=>address.reset()});}}>
                        <Field label="عنوان"><Input value={address.data.title} onChange={(e)=>address.setData('title',e.target.value)}/></Field><Field label="استان"><Input value={address.data.province} onChange={(e)=>address.setData('province',e.target.value)}/></Field>
                        <Field label="شهر"><Input value={address.data.city} onChange={(e)=>address.setData('city',e.target.value)}/></Field><Field label="کدپستی"><Input dir="ltr" value={address.data.postal_code} onChange={(e)=>address.setData('postal_code',e.target.value)}/></Field>
                        <div className="sm:col-span-2"><Field label="نشانی"><textarea required className={textareaClass} value={address.data.address} onChange={(e)=>address.setData('address',e.target.value)}/></Field><FormErrors errors={address.errors}/><Button className="mt-2" type="submit" variant="outline" disabled={address.processing}>افزودن آدرس</Button></div>
                    </form>
                </Section>
            </div>
            <div className="grid gap-4 xl:grid-cols-2">
                <Section title="یادداشت‌ها و سوابق ارتباط" icon={<MessageSquare className="size-5 text-muted-foreground"/>}>
                    <form className="mb-4 space-y-2" onSubmit={(e)=>{e.preventDefault();note.post(url+'/notes',{preserveScroll:true,onSuccess:()=>note.reset()});}}>
                        <textarea required className={textareaClass} maxLength={4000} placeholder="شرح تماس، نیاز مشتری یا نتیجه مذاکره" value={note.data.content} onChange={(e)=>note.setData('content',e.target.value)}/><FormErrors errors={note.errors}/><Button type="submit" disabled={note.processing}>ثبت یادداشت</Button>
                    </form>
                    <div className="space-y-2">{notes.map((n)=><article key={n.id} className="rounded-lg border p-3"><p className="text-xs text-muted-foreground">{n.author ?? 'کاربر'} · {dateFa(n.at)}</p><p className="mt-2 whitespace-pre-wrap break-words text-sm">{n.content}</p></article>)}{!notes.length&&<p className="text-sm text-muted-foreground">هنوز یادداشتی ثبت نشده است.</p>}</div>
                </Section>
                <Section title="پیگیری‌های فروش" icon={<CalendarClock className="size-5 text-muted-foreground"/>}>
                    <form className="mb-4 grid gap-3 sm:grid-cols-2" onSubmit={(e)=>{e.preventDefault();followup.post(url+'/followups',{preserveScroll:true,onSuccess:()=>followup.reset('subject','due_at')});}}>
                        <div className="sm:col-span-2"><Field label="موضوع پیگیری"><Input required maxLength={200} value={followup.data.subject} onChange={(e)=>followup.setData('subject',e.target.value)}/></Field></div>
                        <Field label="موعد به ساعت تهران"><Input required type="datetime-local" dir="ltr" value={followup.data.due_at} onChange={(e)=>followup.setData('due_at',e.target.value)}/></Field>
                        <Field label="مسئول پیگیری"><ChoiceSelect empty="کاربر فعلی" options={options.users} value={followup.data.assigned_user_id} onChange={(v)=>followup.setData('assigned_user_id',v)}/></Field>
                        <div className="sm:col-span-2"><FormErrors errors={followup.errors}/><Button type="submit" disabled={followup.processing}>برنامه‌ریزی پیگیری</Button></div>
                    </form>
                    <div className="space-y-2">{followups.map((row)=><FollowupCard key={row.id} row={row} url={url}/>)}{!followups.length&&<p className="text-sm text-muted-foreground">هنوز پیگیری تعریف نشده است.</p>}</div>
                </Section>
            </div>
        </main>
    </>;
}
