<?php

/**
 * یک دور تست مستقل ASA-017: قرارداد واقعی Customer با داده ساختگی فقط در Http::fake،
 * واردات تکرارپذیر، عدم حذف اطلاعات فروش، کنترل دسترسی و تکمیل پیگیری.
 * قبل از تست، اسکریپت فعال‌سازی GET Customer اجرا شده باشد.
 */
use App\Models\User;
use App\Modules\Customers\Application\Actions\SyncHolooCustomers;
use App\Modules\Customers\Application\Queries\CustomerDirectory;
use App\Modules\Customers\Infrastructure\Holoo\HolooCustomerNormalizer;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'holoo.enabled'=>true,'holoo.url'=>'https://holoo.example.test/TncHoloo/api','holoo.username'=>'test-only',
        'holoo.password_base64'=>base64_encode('test-only'),'holoo.database'=>'Holoo1','holoo.instance_key'=>'customers-test',
        'customers.financial_all_active'=>true,
    ]);
    Http::preventStrayRequests();
});

function asa017CustomerFake(string $balance='51700000.12345', bool $duplicate=false): void
{
    $buyer=['ErpCode'=>'buyer-001=','Code'=>'00001','Name'=>'خریدار آزمایشی','IsPurchaser'=>'true',
        'IsSeller'=>'false','IsBlackList'=>'false','Type'=>2,'Mobile'=>'09120000000','Mandeh'=>$balance,'Credit'=>'100000000',
        'City'=>'تهران','Ostan'=>'تهران','Address'=>'آدرس ساختگی تست'];
    $seller=['ErpCode'=>'seller-001=','Code'=>'00002','Name'=>'تامین‌کننده تست','IsPurchaser'=>false];
    $rows=$duplicate?[$buyer,$buyer]:[$buyer,$seller];
    Http::fake(function(Request $request)use($rows){
        $path=parse_url($request->url(),PHP_URL_PATH);
        if (str_ends_with($path,'/Login')) return Http::response(['Login'=>['State'=>true,'Token'=>'test-token']],200);
        expect($request->method())->toBe('GET');
        expect(str_ends_with($path,'/Customer'))->toBeTrue();
        parse_str((string)parse_url($request->url(),PHP_URL_QUERY),$query);
        expect($query['purchaser'] ?? null)->toBe('true');
        return Http::response(['customer'=>$rows],200);
    });
}

test('dry run writes no customers and apply excludes seller only',function(){
    asa017CustomerFake();
    $this->artisan('customers:sync-holoo')->assertSuccessful();
    expect(DB::table('customers')->count())->toBe(0);
    $this->artisan('customers:sync-holoo',['--apply'=>true])->assertSuccessful();
    expect(DB::table('customers')->count())->toBe(1);
    expect(DB::table('customer_identities')->value('external_code'))->toBe('00001');
    expect(DB::table('customer_holoo_profiles')->count())->toBe(1);
    expect(DB::table('integration_sync_runs')->where('resource','customers')->where('status','succeeded')->count())->toBe(1);
});

test('resync updates ERP profile without overwriting customer classification or sales note',function(){
    asa017CustomerFake();
    app(SyncHolooCustomers::class)->execute(true);
    $id=DB::table('customers')->value('id');
    $user=User::factory()->create(['is_active'=>true]);
    DB::table('customers')->where('id',$id)->update(['display_name'=>'نام محلی','lifecycle_status'=>'active','assigned_user_id'=>$user->id]);
    DB::table('customer_notes')->insert(['customer_id'=>$id,'user_id'=>$user->id,'content'=>'یادداشت محلی','created_at'=>now(),'updated_at'=>now()]);
    asa017CustomerFake('9000000');
    app(SyncHolooCustomers::class)->execute(true);
    expect(DB::table('customers')->count())->toBe(1);
    expect(DB::table('customers')->value('display_name'))->toBe('نام محلی');
    expect(DB::table('customers')->value('lifecycle_status'))->toBe('active');
    expect(DB::table('customer_notes')->count())->toBe(1);
    expect((float)DB::table('customer_holoo_profiles')->value('balance'))->toBe(9000000.0);
    expect(app(CustomerDirectory::class)->listing([],false)['customers']->items()[0]['balance'])->toBeNull();
});

test('duplicate ERP id blocks entire import and precise decimal normalizer is conservative',function(){
    asa017CustomerFake(duplicate:true);
    expect(fn()=>app(SyncHolooCustomers::class)->execute(true))->toThrow(HolooException::class,'CUSTOMER_DUPLICATE_ERP_ID');
    expect(DB::table('customers')->count())->toBe(0);
    $n=app(HolooCustomerNormalizer::class);
    expect($n->decimal('21706092.30778'))->toBe('21706092.30778');
    expect($n->decimal('-5.00005E8'))->toBe('-500005000');
    expect($n->decimal('1.0000001'))->toBeNull();
    expect($n->decimal(null))->toBeNull();
});

test('active user can register and complete local followup with no Holoo call',function(){
    $user=User::factory()->create(['is_active'=>true]);
    $this->actingAs($user)->post('/customers',['display_name'=>'سرنخ تست','mobile'=>'09120000000'])->assertRedirect();
    $id=DB::table('customers')->value('id'); $uuid=DB::table('customers')->value('uuid');
    $this->post('/customers/'.$uuid.'/followups',['subject'=>'تماس','due_at'=>'2027-01-01T11:30','assigned_user_id'=>$user->id])->assertRedirect();
    $followup=DB::table('customer_follow_ups')->where('customer_id',$id)->value('id');
    $this->patch('/customers/'.$uuid.'/followups/'.$followup,['result'=>'تماس انجام شد'])->assertRedirect();
    expect(DB::table('customer_follow_ups')->where('id',$followup)->value('result'))->toBe('تماس انجام شد');
    Http::assertNothingSent();
    $inactive=User::factory()->create(['is_active'=>false]);
    $this->actingAs($inactive)->post('/customers',['display_name'=>'نباید ثبت شود'])->assertForbidden();
    expect(DB::table('customers')->count())->toBe(1);
});
