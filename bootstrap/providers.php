<?php

use App\Modules\Customers\Providers\CustomersServiceProvider;
use App\Modules\ExcelTools\Providers\ExcelToolsServiceProvider;
use App\Modules\ImageManager\Providers\ImageManagerServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CustomersServiceProvider::class,
    ExcelToolsServiceProvider::class,
    ImageManagerServiceProvider::class,
];
