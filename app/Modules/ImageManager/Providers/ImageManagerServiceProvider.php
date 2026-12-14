<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Providers;

use Illuminate\Support\ServiceProvider;

final class ImageManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        \Illuminate\Support\Facades\Storage::extend('verified-ftps', function ($app, array $config) {
            $adapter = new \App\Modules\ImageManager\Infrastructure\Storage\VerifiedFtpsAdapter($config);
            return new \Illuminate\Filesystem\FilesystemAdapter(new \League\Flysystem\Filesystem($adapter, $config), $adapter, $config);
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([\App\Modules\ImageManager\Console\ProbeFtpsCommand::class, \App\Modules\ImageManager\Console\ProbeFtpsWriteCommand::class, \App\Modules\ImageManager\Console\ImportFtpsImagesCommand::class]);
        }

        $this->loadMigrationsFrom(
            __DIR__.'/../Infrastructure/Database/Migrations'
        );

        $this->loadRoutesFrom(
            __DIR__.'/../Routes/web.php'
        );
    }
}
