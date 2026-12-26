<?php

declare(strict_types=1);

use App\Modules\ProductGallery\Application\GalleryManifestBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** تست‌ها فقط در مسیر موقت و دیتابیس SQLite حافظه اجرا می‌شوند؛ نه روی گالری واقعی و نه هلو. */
beforeEach(function () {
    $this->galleryDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'asa-gallery-test-'.bin2hex(random_bytes(8));
    mkdir($this->galleryDir, 0700, true);
    config([
        'product-gallery.manifest_path' => $this->galleryDir.'/manifest.json',
        'product-gallery.metadata_path' => $this->galleryDir.'/metadata.json',
        'product-gallery.auto_sync' => false,
        'product-gallery.site.enabled' => false,
        'cache.default' => 'array',
    ]);
});

afterEach(function () {
    DB::purge('gallery_site');
    File::deleteDirectory($this->galleryDir);
});

test('gallery selects one valid image per exact code and publishes only safe fields', function () {
    $manifest = app(GalleryManifestBuilder::class)->build(
        ['001.png', '001.webp', '001.avif', '../secret.webp', 'asa-tmp-123.webp', 'Z.png'],
        [['code' => '001', 'name' => 'ظرف آسا', 'categories' => ['بلور'], 'price' => 999, 'customer' => 'secret']]
    );

    expect($manifest['items'])->toBe([
        ['file' => '001.webp', 'name' => 'ظرف آسا', 'categories' => ['بلور']],
        ['file' => 'Z.png', 'name' => null, 'categories' => []],
    ]);
});

test('gallery dry run and invalid listing never overwrite the existing manifest', function () {
    $path = config('product-gallery.manifest_path');
    $original = json_encode(['schema' => 1, 'files' => ['001.webp']], JSON_THROW_ON_ERROR);
    file_put_contents($path, $original);
    $this->artisan('gallery:sync --from-manifest --dry-run')->assertSuccessful();
    expect(file_get_contents($path))->toBe($original);

    $list = $this->galleryDir.'/listing.txt';
    file_put_contents($list, 'invalid.txt');
    $this->artisan('gallery:sync', ['--from-file' => $list])->assertFailed();
    expect(file_get_contents($path))->toBe($original);
});

test('existing names and categories persist when private metadata file is absent', function () {
    $path = config('product-gallery.manifest_path');
    $items = [['file' => '001.webp', 'name' => 'ظرف', 'categories' => ['مجموعه آسا']]];
    file_put_contents($path, json_encode(['schema' => 3, 'items' => $items], JSON_THROW_ON_ERROR));
    $this->artisan('gallery:sync --from-manifest')->assertSuccessful();
    expect(json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)['items'])->toBe($items);
});

test('gallery reads only public catalog metadata from named database connection', function () {
    config([
        'product-gallery.site.enabled' => true,
        'database.connections.gallery_site' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'username' => 'fixture', 'prefix' => '',
        ],
    ]);
    $db = DB::connection('gallery_site');
    $schema = $db->getSchemaBuilder();
    $schema->create('categories', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('is_active');
    });
    $schema->create('products', function (Blueprint $table) {
        $table->id();
        $table->string('code');
        $table->string('name');
        $table->unsignedBigInteger('category_id');
        $table->boolean('is_active');
        $table->decimal('price');
    });
    $db->table('categories')->insert(['id' => 1, 'name' => 'بلور', 'is_active' => true]);
    $db->table('products')->insert([
        ['code' => '001', 'name' => 'ظرف', 'category_id' => 1, 'is_active' => true, 'price' => 100],
        ['code' => '002', 'name' => 'خصوصی', 'category_id' => 1, 'is_active' => false, 'price' => 300],
    ]);
    $this->artisan('gallery:catalog --dry-run')->assertSuccessful();
    expect(is_file(config('product-gallery.metadata_path')))->toBeFalse();
    $this->artisan('gallery:catalog')->assertSuccessful();
    $metadata = json_decode(file_get_contents(config('product-gallery.metadata_path')), true, 512, JSON_THROW_ON_ERROR);
    expect($metadata)->toBe([['code' => '001', 'name' => 'ظرف', 'categories' => ['بلور']]]);
    expect($db->table('products')->count())->toBe(2);
});
