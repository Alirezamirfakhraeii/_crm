<?php

declare(strict_types=1);

namespace App\Modules\Customers\Presentation\Http\Controllers;

use App\Modules\Customers\Application\Queries\CustomerDirectory;
use App\Modules\Customers\Domain\Enums\CustomerLifecycleStatus;
use App\Modules\Integrations\Application\Actions\QueueHolooOperation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * دریافت درخواست‌های پنل مشتریان؛ اعتبارسنجی سمت سرور و نوشتن فقط داده‌های CRM.
 * عملیات هلو از Queue قبلی انجام می‌شود؛ نه از فرم یا Browser.
 */
final class CustomerController
{
    /** لیست مشتریان با فیلتر و دسترسی مالی سرور. */
    public function index(Request $request, CustomerDirectory $directory): Response
    {
        $filters = $request->validate([
            'q'=>'nullable|string|max:150','province'=>'nullable|string|max:100','city'=>'nullable|string|max:100',
            'type'=>'nullable|integer|min:1','owner'=>'nullable|integer|min:1','lifecycle'=>['nullable',Rule::enum(CustomerLifecycleStatus::class)],
            'source'=>'nullable|in:holoo,crm','blacklist'=>'nullable|in:yes,no','followup'=>'nullable|in:overdue,pending',
        ]);
        return Inertia::render('customers/index',$directory->listing($filters,$request->user()->can('view-customer-financial')));
    }

    /** نمایش پرونده تنها با UUID مشتری موجود و غیرحذف‌شده. */
    public function show(Request $request, string $uuid, CustomerDirectory $directory): Response
    {
        return Inertia::render('customers/show',$directory->detail($uuid,$request->user()->can('view-customer-financial')));
    }

    /** درخواست Sync با همان قفل/صف مشترک Integrations؛ اجرای تکراری ارسال نمی‌شود. */
    public function sync(QueueHolooOperation $queue): RedirectResponse
    {
        $queue->execute('customers');
        return back(303);
    }

    /** ثبت سرنخ محلی، مستقل از هلو؛ هیچ ادغام خودکاری روی شماره مشترک انجام نمی‌شود. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['display_name'=>'required|string|max:250','mobile'=>'nullable|string|max:60']);
        $uuid = (string) Str::uuid();
        DB::transaction(function () use ($data,$uuid,$request): void {
            $id = DB::table('customers')->insertGetId([
                'uuid'=>$uuid,'customer_code'=>'CRM-'.(string)Str::ulid(),'display_name'=>$data['display_name'],
                'entity_type'=>'unknown','lifecycle_status'=>'lead','assigned_user_id'=>$request->user()->id,
                'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
            ]);
            if (!empty($data['mobile'])) $this->saveContact($id,'mobile',$data['mobile'],'mobile');
        });
        return redirect()->route('customers.show',['uuid'=>$uuid],303);
    }

    /** دسته‌بندی و مسئول فروش محلی؛ هیچ رزفیلد هلو یا هویت خارجی تغییر نمی‌کند. */
    public function update(Request $request, string $uuid): RedirectResponse
    {
        $id = $this->id($uuid);
        $data = $request->validate([
            'display_name'=>'required|string|max:250','lifecycle_status'=>['required',Rule::enum(CustomerLifecycleStatus::class)],
            'customer_type_id'=>['nullable','integer',Rule::exists('customer_types','id')->where('is_active',true)],
            'acquisition_source_id'=>['nullable','integer',Rule::exists('customer_sources','id')->where('is_active',true)],
            'assigned_user_id'=>['nullable','integer',Rule::exists('users','id')->where('is_active',true)],
            'tag_ids'=>'present|array|max:50','tag_ids.*'=>['integer','distinct',Rule::exists('customer_tags','id')->where('is_active',true)],
        ]);
        DB::transaction(function () use ($data,$id,$request): void {
            DB::table('customers')->where('id',$id)->lockForUpdate()->first();
            DB::table('customers')->where('id',$id)->update([
                'display_name'=>$data['display_name'],'lifecycle_status'=>$data['lifecycle_status'],
                'customer_type_id'=>$data['customer_type_id'] ?? null,'acquisition_source_id'=>$data['acquisition_source_id'] ?? null,
                'assigned_user_id'=>$data['assigned_user_id'] ?? null,'updated_at'=>now(),
            ]);
            // فقط برچسب‌های فعال مدیریت می‌شوند؛ برچسب تاریخی غیرفعال حفظ می‌شود.
            $active = DB::table('customer_tags')->where('is_active',true)->select('id');
            DB::table('customer_tag')->where('customer_id',$id)->whereIn('customer_tag_id',$active)->whereNotIn('customer_tag_id',$data['tag_ids'])->delete();
            $rows = array_map(fn ($tag)=>['customer_id'=>$id,'customer_tag_id'=>$tag,'assigned_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()],$data['tag_ids']);
            if ($rows!==[]) DB::table('customer_tag')->insertOrIgnore($rows);
        });
        return back(303);
    }

    /** ثبت یادداشت با نویسنده واقعی حساب واردشده. */
    public function note(Request $request, string $uuid): RedirectResponse
    {
        $data = $request->validate(['content'=>'required|string|max:4000']);
        DB::table('customer_notes')->insert(['customer_id'=>$this->id($uuid),'user_id'=>$request->user()->id,
            'content'=>$data['content'],'is_pinned'=>false,'created_at'=>now(),'updated_at'=>now()]);
        return back(303);
    }

    /** افزودن مخاطب محلی، با نرمال‌سازی ارقام و جلوگیری از ردیف تکراری در همان پرونده. */
    public function contact(Request $request,string $uuid): RedirectResponse
    {
        $data = $request->validate(['type'=>'required|in:mobile,phone,email,whatsapp,telegram,other','value'=>'required|string|max:255']);
        $this->saveContact($this->id($uuid),$data['type'],$data['value']);
        return back(303);
    }

    private function saveContact(int $id,string $type,string $value,string $field = 'value'): void
    {
        $normalized = strtr(trim($value),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY),str_split('0123456789')));
        $normalized = strtr($normalized,array_combine(preg_split('//u','٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('0123456789')));
        $normalized = in_array($type,['mobile','phone','whatsapp'],true) ? preg_replace('/[\s()\-]+/u','',$normalized) : mb_strtolower($normalized);
        if (in_array($type,['mobile','phone','whatsapp'],true)) {
            if (str_starts_with($normalized,'+98')) $normalized='0'.substr($normalized,3);
            if (str_starts_with($normalized,'0098')) $normalized='0'.substr($normalized,4);
            if (!preg_match('/^\+?\d{5,20}$/D',$normalized)) throw ValidationException::withMessages([$field=>'شماره معتبر نیست.']);
        }
        if ($type==='email' && !filter_var($normalized,FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages([$field=>'ایمیل معتبر نیست.']);
        DB::table('customer_contacts')->insertOrIgnore(['customer_id'=>$id,'type'=>$type,'value'=>trim($value),
            'normalized_value'=>$normalized,'is_primary'=>false,'created_at'=>now(),'updated_at'=>now()]);
    }

    /** آدرس تکمیلی CRM؛ هیچ فیلد نشانی هلو بازنویسی نمی‌شود. */
    public function address(Request $request,string $uuid): RedirectResponse
    {
        $data = $request->validate(['title'=>'nullable|string|max:100','province'=>'nullable|string|max:100','city'=>'nullable|string|max:100',
            'address'=>'required|string|max:4000','postal_code'=>'nullable|string|max:20']);
        DB::table('customer_addresses')->insert([...$data,'customer_id'=>$this->id($uuid),'type'=>'other','is_primary'=>false,'created_at'=>now(),'updated_at'=>now()]);
        return back(303);
    }

    /** موعد فرم بر مبنای ساعت تهران است؛ ذخیره به UTC و نمایش در UI محلی انجام می‌شود. */
    public function followup(Request $request,string $uuid): RedirectResponse
    {
        $data=$request->validate(['subject'=>'required|string|max:200','due_at'=>'required|date_format:Y-m-d\TH:i',
            'assigned_user_id'=>['nullable','integer',Rule::exists('users','id')->where('is_active',true)]]);
        $due=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$data['due_at'],'Asia/Tehran')->utc();
        DB::table('customer_follow_ups')->insert(['customer_id'=>$this->id($uuid),'created_by'=>$request->user()->id,
            'assigned_user_id'=>$data['assigned_user_id'] ?? $request->user()->id,'subject'=>$data['subject'],'due_at'=>$due,
            'created_at'=>now(),'updated_at'=>now()]);
        return back(303);
    }

    /** تکمیل پیگیری: شناسه باید متعلق به همان مشتری باشد؛ نتیجه تاریخی دستکاری نمی‌شود. */
    public function complete(Request $request,string $uuid,int $followup): RedirectResponse
    {
        $data=$request->validate(['result'=>'required|string|max:4000']);
        $query=DB::table('customer_follow_ups')->where('customer_id',$this->id($uuid))->where('id',$followup);
        abort_unless((clone $query)->exists(),404);
        $query->whereNull('completed_at')->update(['result'=>$data['result'],'completed_at'=>now(),
            'completed_by'=>$request->user()->id,'updated_at'=>now()]);
        return back(303);
    }

    /** ساخت دسته، منبع یا برچسب در جداول قبلی؛ کد داخلی ثابت و یکتا است. */
    public function classification(Request $request,string $kind): RedirectResponse
    {
        $data=$request->validate(['name'=>'required|string|max:100']);
        $table=match($kind){'types'=>'customer_types','sources'=>'customer_sources','tags'=>'customer_tags',default=>abort(404)};
        $name=trim($data['name']);
        abort_if($name==='',422);
        $code='custom-'.substr(hash('sha256',mb_strtolower($name)),0,32);
        $row=['code'=>$code,'name'=>$name,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()];
        if ($kind==='tags') $row['color']='#00518C'; else $row['sort_order']=100;
        DB::table($table)->insertOrIgnore($row);
        return back(303);
    }

    /** جلوگیری از کار روی مشتری حذف‌شده یا UUID نامعتبر. */
    private function id(string $uuid): int
    {
        $id=DB::table('customers')->where('uuid',$uuid)->whereNull('deleted_at')->value('id');
        abort_if($id===null,404);
        return (int)$id;
    }
}
