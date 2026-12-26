<?php

declare(strict_types=1);

namespace App\Modules\Customers\Application\Queries;

use App\Modules\Customers\Domain\Enums\CustomerLifecycleStatus;
use App\Modules\Integrations\Application\Actions\QueueHolooOperation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * مدل خواندن لیست و پرونده مشتری. همه Queryها از PostgreSQL/CRM هستند، نه هلو.
 * هویت فقط از اتصال تنظیم‌شده انتخاب و هر مشتری حداکثر یک بار در لیست دیده می‌شود.
 */
final class CustomerDirectory
{
    /** اتصال پروفایل هلو با هویت قبلی بدون تکثیر ردیف‌ها یا وابستگی به فاکتورها. */
    private function base(): Builder
    {
        $identity = DB::table('customer_identities')->where('system', 'holoo')
            ->where('instance_key', (string) config('holoo.instance_key'))
            ->groupBy('customer_id')->selectRaw('customer_id, MAX(id) AS identity_id');
        return DB::table('customers as c')->whereNull('c.deleted_at')
            ->leftJoinSub($identity, 'selected', 'selected.customer_id', '=', 'c.id')
            ->leftJoin('customer_identities as ci', 'ci.id', '=', 'selected.identity_id')
            ->leftJoin('customer_holoo_profiles as h', 'h.customer_identity_id', '=', 'ci.id')
            ->leftJoin('customer_types as t', 't.id', '=', 'c.customer_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.assigned_user_id');
    }

    /** فیلترها و صفحه‌بندی ۲۵ ردیفی در دیتابیس؛ مجوز حسابداری قبل از انتخاب ستون اعمال می‌شود. */
    public function listing(array $filters, bool $financial): array
    {
        $base = $this->base();
        $query = clone $base;
        if (($search = trim((string) ($filters['q'] ?? ''))) !== '') {
            $search = str_replace(['ي','ك','!','%','_'], ['ی','ک','!!','!%','!_'], $search);
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function (Builder $q) use ($pattern): void {
                foreach (['c.display_name','c.customer_code','ci.external_code','h.name','h.mobile','h.phone','h.city','h.province'] as $field) {
                    $q->orWhereRaw("LOWER(REPLACE(REPLACE(COALESCE($field, ''), 'ي', 'ی'), 'ك', 'ک')) LIKE ? ESCAPE '!'", [$pattern]);
                }
                $q->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('customer_contacts as cc')
                    ->whereColumn('cc.customer_id','c.id')->whereRaw("LOWER(cc.normalized_value) LIKE ? ESCAPE '!'", [$pattern]));
            });
        }
        foreach (['province'=>'h.province','city'=>'h.city','type'=>'c.customer_type_id','owner'=>'c.assigned_user_id','lifecycle'=>'c.lifecycle_status'] as $key => $field) {
            if (isset($filters[$key]) && $filters[$key] !== '') $query->where($field, $filters[$key]);
        }
        if (($filters['source'] ?? '') === 'holoo') $query->whereNotNull('ci.id');
        if (($filters['source'] ?? '') === 'crm') $query->whereNull('ci.id');
        if (($filters['blacklist'] ?? '') === 'yes') $query->where('h.is_blacklisted', true);
        if (($filters['blacklist'] ?? '') === 'no') $query->where('h.is_blacklisted', false);

        if (in_array($filters['followup'] ?? '', ['overdue','pending'], true)) {
            $query->whereExists(fn ($sub)=>$sub->selectRaw('1')->from('customer_follow_ups as f')->whereColumn('f.customer_id','c.id')
                ->whereNull('f.completed_at')->when(($filters['followup'] ?? '')==='overdue',fn($q)=>$q->where('f.due_at','<',now())));
        }
        $columns = ['c.id','c.uuid','c.display_name','c.customer_code','c.lifecycle_status','c.is_active',
            'ci.external_code','h.name as holoo_name','h.mobile','h.phone','h.province','h.city','h.is_blacklisted',
            'h.last_synced_at','t.name as customer_type','u.name as assigned_name'];
        if ($financial) $columns[] = 'h.balance';
        $page = $query->select($columns)
            ->addSelect([
                'local_mobile'=>DB::table('customer_contacts')->whereColumn('customer_id','c.id')->where('type','mobile')->orderByDesc('is_primary')->orderBy('id')->limit(1)->select('value'),
                'local_phone'=>DB::table('customer_contacts')->whereColumn('customer_id','c.id')->where('type','phone')->orderByDesc('is_primary')->orderBy('id')->limit(1)->select('value'),
            ])->orderBy('c.display_name')->orderBy('c.id')->paginate(25)->withQueryString()
            ->through(fn ($r) => [
                'uuid'=>$r->uuid,'name'=>$r->display_name,'code'=>$r->external_code ?? $r->customer_code,
                'crm_code'=>$r->customer_code,'holoo_name'=>$r->holoo_name,'mobile'=>$r->mobile ?? $r->local_mobile,'phone'=>$r->phone ?? $r->local_phone,
                'province'=>$r->province,'city'=>$r->city,'lifecycle'=>$r->lifecycle_status,'active'=>(bool)$r->is_active,
                'blacklisted'=>$r->is_blacklisted === null ? null : (bool)$r->is_blacklisted,
                'type'=>$r->customer_type,'owner'=>$r->assigned_name,
                'balance'=>$financial && $r->balance !== null ? (string)$r->balance : null,
                'synced_at'=>$this->iso($r->last_synced_at),
            ]);
        $source = DB::table('integration_connections')->where('system','holoo')->where('instance_key',(string)config('holoo.instance_key'))->first();
        $runs = DB::table('integration_sync_runs')->where('integration_connection_id',$source?->id)->where('resource','customers');
        $run = (clone $runs)->orderByDesc('id')->first();
        $success = (clone $runs)->where('status','succeeded')->orderByDesc('id')->first();
        return [
            'customers'=>$page,'filters'=>$filters,
            'options'=>$this->options(),
            'provinces'=>DB::table('customer_holoo_profiles as p')->join('customer_identities as i','i.id','=','p.customer_identity_id')
                ->where('i.system','holoo')->where('i.instance_key',(string)config('holoo.instance_key'))
                ->whereNotNull('p.province')->distinct()->orderBy('p.province')->pluck('p.province'),
            'cities'=>DB::table('customer_holoo_profiles as p')->join('customer_identities as i','i.id','=','p.customer_identity_id')
                ->where('i.system','holoo')->where('i.instance_key',(string)config('holoo.instance_key'))
                ->when(!empty($filters['province']), fn ($q)=>$q->where('p.province',$filters['province']))
                ->whereNotNull('p.city')->distinct()->orderBy('p.city')->pluck('p.city'),
            'stats'=>[
                'all'=>(clone $base)->count('c.id'),
                'holoo'=>(clone $base)->whereNotNull('ci.id')->count('c.id'),
                'unassigned'=>(clone $base)->whereNull('c.assigned_user_id')->count('c.id'),
                'overdue'=>DB::table('customer_follow_ups as f')->join('customers as c','c.id','=','f.customer_id')->whereNull('c.deleted_at')
                    ->whereNull('f.completed_at')->where('f.due_at','<',now())->count(),
            ],
            'sync'=>[
                'enabled'=>(bool)config('holoo.enabled') && ($source===null || (bool)$source->is_enabled),
                'state'=>Cache::get(QueueHolooOperation::key((string)config('holoo.instance_key'),'customers')),
                'last_success'=>$this->iso($success?->source_observed_at),'last_attempt'=>$this->iso($run?->finished_at),
                'message'=>$run?->error_code,'status'=>$run?->status,'rows'=>(int)($success?->rows_processed ?? 0),
            ],
            'financial'=>$financial,'money_unit'=>(string)config('customers.money_unit','ریال'),
        ];
    }

    /** پرونده یک مشتری: اطلاعات هلو و اطلاعات محلی جدا نمایش داده می‌شوند. */
    public function detail(string $uuid, bool $financial): array
    {
        $columns = ['c.id','c.uuid','c.customer_code','c.display_name','c.lifecycle_status','c.entity_type','c.is_active',
            'c.assigned_user_id','c.customer_type_id','c.acquisition_source_id','ci.external_code','ci.external_id',
            'h.name as holoo_name','h.entity_type as holoo_entity_type','h.mobile','h.phone','h.fax','h.email',
            'h.province','h.city','h.district','h.address','h.postal_code','h.job','h.is_purchaser','h.is_seller',
            'h.is_blacklisted','h.price_type','h.last_synced_at','t.name as customer_type','u.name as assigned_name'];
        if ($financial) array_push($columns,'h.balance','h.credit','h.floating_cheques','h.uncashed_cheques','h.balance_type');
        $r = $this->base()->where('c.uuid',$uuid)->first($columns);
        abort_if(!$r,404);
        $customer = (array)$r;
        unset($customer['id']);
        $customer['last_synced_at'] = $this->iso($r->last_synced_at);
        foreach (['balance','credit','floating_cheques','uncashed_cheques'] as $f) {
            $customer[$f] = $financial && isset($r->{$f}) ? (string)$r->{$f} : null;
        }
        foreach (['is_active','is_purchaser','is_seller','is_blacklisted'] as $f) {
            $customer[$f] = $r->{$f} === null ? null : (bool)$r->{$f};
        }
        $notes = DB::table('customer_notes as n')->leftJoin('users as u','u.id','=','n.user_id')->where('n.customer_id',$r->id)
            ->whereNull('n.deleted_at')->orderByDesc('n.created_at')->orderByDesc('n.id')->limit(50)
            ->get(['n.id','n.content','n.created_at','u.name as author'])->map(fn ($row)=>[
                'id'=>$row->id,'content'=>$row->content,'author'=>$row->author,'at'=>$this->iso($row->created_at),
            ]);
        $followups = DB::table('customer_follow_ups as f')->leftJoin('users as u','u.id','=','f.assigned_user_id')
            ->where('f.customer_id',$r->id)->orderByRaw('CASE WHEN f.completed_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('f.due_at')->limit(100)->get(['f.id','f.subject','f.due_at','f.completed_at','f.result','u.name as owner'])
            ->map(fn ($row)=>['id'=>$row->id,'subject'=>$row->subject,'due_at'=>$this->iso($row->due_at),'completed_at'=>$this->iso($row->completed_at),
                'result'=>$row->result,'owner'=>$row->owner,'overdue'=>$row->completed_at===null && CarbonImmutable::parse($row->due_at)->lt(now())]);
        return [
            'customer'=>$customer,'options'=>$this->options(),
            'tag_ids'=>DB::table('customer_tag')->where('customer_id',$r->id)->pluck('customer_tag_id')->map(fn($id)=>(int)$id),
            'contacts'=>DB::table('customer_contacts')->where('customer_id',$r->id)->orderByDesc('is_primary')->get(['id','type','label','value']),
            'addresses'=>DB::table('customer_addresses')->where('customer_id',$r->id)->orderByDesc('is_primary')->get(['id','type','title','province','city','address','postal_code']),
            'notes'=>$notes,'followups'=>$followups,'financial'=>$financial,'money_unit'=>(string)config('customers.money_unit','ریال'),
        ];
    }

    /** گزینه‌های مشترک لیست و فرم؛ فقط نام و شناسه کاربران فعال به UI می‌رسد. */
    private function options(): array
    {
        return [
            'users'=>DB::table('users')->where('is_active',true)->orderBy('name')->get(['id','name']),
            'types'=>DB::table('customer_types')->where('is_active',true)->orderBy('sort_order')->orderBy('name')->get(['id','name']),
            'sources'=>DB::table('customer_sources')->where('is_active',true)->orderBy('sort_order')->orderBy('name')->get(['id','name']),
            'tags'=>DB::table('customer_tags')->where('is_active',true)->orderBy('name')->get(['id','name','color']),
            'lifecycles'=>array_map(fn ($case)=>['value'=>$case->value,'name'=>$case->label()],CustomerLifecycleStatus::cases()),
        ];
    }

    private function iso(mixed $at): ?string { return $at===null ? null : CarbonImmutable::parse($at)->utc()->toIso8601String(); }
}
