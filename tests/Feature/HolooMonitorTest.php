<?php

/**
 * تست‌های ASA-016: عدم ارسال اطلاعات محرمانه، ثبت کد وضعیت واقعی،
 * رفتار در قطعی و کنترل دسترسی. همه پاسخ‌ها fake هستند؛ به هلو واقعی متصل نمی‌شوند.
 */
use App\Models\User;
use App\Modules\Integrations\Application\Actions\ReadHolooWebhookStatus;
use App\Modules\Integrations\Application\Queries\HolooMonitorReader;
use App\Modules\Integrations\Infrastructure\Holoo\HolooRequestTelemetry;
use App\Modules\Integrations\Jobs\RunHolooOperation;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'holoo.enabled' => true, 'holoo.url' => 'https://erp.example.test/api',
        'holoo.username' => 'test', 'holoo.password_base64' => base64_encode('test-password'),
        'holoo.database' => 'test', 'holoo.instance_key' => 'monitor-test',
        'inventory.price_reference_warehouse_code' => 'adl-test',
        'holoo-monitor.allow_all_active' => true, 'holoo-monitor.log_enabled' => true,
    ]);
    Http::preventStrayRequests();
});

// ثبت درخواست واقعیِ شبیه‌سازی‌شده در لایه Guzzle و حفظ پاسخ اصلی.
test('telemetry logs status and never stores query headers or payload', function () {
    $middleware = app(HolooRequestTelemetry::class);
    $handler = $middleware(fn () => Create::promiseFor(new PsrResponse(403, [], 'private response')));
    $response = $handler(new PsrRequest('GET', 'https://erp.example.test/api/Product?secret=test', ['Authorization' => 'Bearer test-secret']), [])->wait();
    expect($response->getStatusCode())->toBe(403);
    $record = DB::table('integration_api_requests')->first();
    expect($record->endpoint)->toBe('Product')->and((int) $record->http_status)->toBe(403);
    expect(json_encode($record))->not->toContain('test-secret', 'private response', '?secret');
    $handler(new PsrRequest('GET', 'https://other.example.test/api/Product'), [])->wait();
    expect(DB::table('integration_api_requests')->count())->toBe(1);
});

// پاسخ ناشناخته با false یا فهرست خالی اشتباه گرفته نمی‌شود.
test('webhook parser is conservative and discards secret fields', function () {
    $reader = app(ReadHolooWebhookStatus::class);
    expect($reader->parseRunning(['State' => true]))->toBeNull();
    expect($reader->parseRunning(['isWebhookRunning' => false]))->toBeFalse();
    expect($reader->parseSubscriptions(['subscriptions' => [['tablename' => 'product', 'apikey' => 'secret']]]))->toBe(['product']);
    expect($reader->parseSubscriptions(['error' => 'bad']))->toBeNull();
});

// اجرای سلامت بدون ایجاد یا تغییر داده موجودی؛ Client مسیرهای GET را به صورت دائمی پشتیبانی می‌کند.
test('health stores only normalized live diagnostics and inventory remains unchanged', function () {
    Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
        '/api/Login' => Http::response(['Login' => ['State' => true, 'Token' => 'test-token']], 200),
        '/api/MainGroup' => Http::response(['mainGroup' => [['Name' => 'Adl', 'ErpCode' => 'adl-test']]], 200),
        '/api/webhookController/isWebhookRunning' => Http::response('true', 200),
        '/api/Webhook/subscribe' => Http::response(['subscriptions' => [['tablename' => 'product', 'apikey' => 'private']]], 200),
        default => Http::response([], 404),
    });
    $this->artisan('holoo:health-check')->assertSuccessful();
    expect(DB::table('products')->count())->toBe(0);
    $monitor = app(HolooMonitorReader::class)->execute('all');
    expect($monitor['state'])->toBe('online')->and($monitor['webhook']['running'])->toBeTrue();
    expect(collect($monitor['webhook']['tables'])->firstWhere('name', 'product')['subscribed'])->toBeTrue();
    expect($monitor['http']['ok'])->toBe(4);
    expect(json_encode($monitor))->not->toContain('test-token', 'private');
});

test('all active users can queue an operation but duplicate and inactive requests cannot', function () {
    Bus::fake();
    $user = User::factory()->create(['username' => 'staff', 'is_active' => true]);
    $this->actingAs($user)->post('/integrations/holoo/operations/probe')->assertRedirect();
    $this->actingAs($user)->post('/integrations/holoo/operations/probe')->assertRedirect();
    Bus::assertDispatchedTimes(RunHolooOperation::class, 1);
    $inactive = User::factory()->create(['username' => 'inactive', 'is_active' => false]);
    $this->actingAs($inactive)->post('/integrations/holoo/operations/probe')->assertForbidden();
});

test('reading dashboard sends no API request and old health is not considered online', function () {
    $now = now();
    $id = DB::table('integration_connections')->insertGetId(['system' => 'holoo', 'instance_key' => 'monitor-test', 'name' => 'test', 'is_enabled' => true]);
    DB::table('integration_sync_runs')->insert(['integration_connection_id' => $id, 'resource' => 'health', 'status' => 'succeeded',
        'started_at' => $now->copy()->subHours(2), 'finished_at' => $now->copy()->subHours(2), 'source_observed_at' => $now->copy()->subHours(2)]);
    expect(app(HolooMonitorReader::class)->execute('all')['state'])->toBe('stale');
    Http::assertNothingSent();
});
