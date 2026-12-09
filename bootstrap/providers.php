<?php

use App\Modules\Customers\Providers\CustomersServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CustomersServiceProvider::class,
];
