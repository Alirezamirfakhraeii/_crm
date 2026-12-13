<?php

declare(strict_types=1);
namespace App\Modules\ImageManager\Console;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Storage, DB};
use App\Modules\ImageManager\Infrastructure\Persistence\Models\{ProductImage,ProductImageActivity};
use App\Modules\ImageManager\Domain\Enums\{ProductImageStatus,ProductImageActivityAction};
use App\Modules\ImageManager\Domain\ValueObjects\ImageCode;
final class ImportFtpsImagesCommand extends Command {
    protected $signature='image-manager:import-ftps {--apply : Persist records}';
    protected $description='Import existing flat WebP library; default dry run, no remote writes';
    public function handle(): int {
        $disk=Storage::disk('product_ftp'); $failed=0; $count=0;
        foreach ($disk->files() as $path) {
            try {
                $code=(new ImageCode(pathinfo($path,PATHINFO_FILENAME)))->value;
                if (ProductImage::withTrashed()->where('code',$code)->orWhere(fn($q)=>$q->where('disk','product_ftp')->where('storage_path',$path))->exists()) { $this->warn('Skip existing: '.$path); continue; }
                $bytes=$disk->get($path); $info=getimagesizefromstring($bytes);
                if (!$info || $info[2]!==IMAGETYPE_WEBP) throw new \RuntimeException('Not WebP');
                if ($this->option('apply')) DB::transaction(function() use($code,$path,$bytes,$info) {
                    $image=ProductImage::create(['code'=>$code,'file_name'=>$path,'disk'=>'product_ftp','storage_path'=>$path,'mime_type'=>'image/webp','optimized_size'=>strlen($bytes),'width'=>$info[0],'height'=>$info[1],'checksum'=>hash('sha256',$bytes),'status'=>ProductImageStatus::Published,'published_at'=>now()]);
                    ProductImageActivity::create(['product_image_id'=>$image->id,'action'=>ProductImageActivityAction::Imported,'new_values'=>['code'=>$code,'storage_path'=>$path]]);
                });
                $count++; $this->line(($this->option('apply')?'Imported: ':'Would import: ').$path);
            } catch (\Throwable $e) { $failed++; $this->error($path.': '.$e->getMessage()); }
        }
        $this->info("Eligible/imported: $count; errors: $failed"); return $failed?self::FAILURE:self::SUCCESS;
    }
}
