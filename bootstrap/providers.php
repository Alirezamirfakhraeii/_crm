<?php

use App\Modules\Customers\Providers\CustomersServiceProvider;
use App\Modules\ExcelTools\Providers\ExcelToolsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CustomersServiceProvider::class,
    ExcelToolsServiceProvider::class,
];
