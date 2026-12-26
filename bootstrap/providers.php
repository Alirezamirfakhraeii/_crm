<?php

use App\Modules\Customers\Providers\CustomersServiceProvider;
use App\Modules\ExcelTools\Providers\ExcelToolsServiceProvider;
use App\Modules\ImageManager\Providers\ImageManagerServiceProvider;
use App\Modules\Integrations\Providers\IntegrationsServiceProvider;
use App\Modules\Inventory\Providers\InventoryServiceProvider;
use App\Modules\Catalog\Providers\CatalogServiceProvider;
use App\Modules\ProductGallery\Providers\ProductGalleryServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CustomersServiceProvider::class,
    ExcelToolsServiceProvider::class,
    ImageManagerServiceProvider::class,
    IntegrationsServiceProvider::class,
    InventoryServiceProvider::class,
    CatalogServiceProvider::class,
    ProductGalleryServiceProvider::class,
];
