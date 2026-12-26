<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Presentation\Http\Controllers;

use App\Modules\Catalog\Application\Queries\ProductCatalogReader;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProductCatalogController
{
    public function index(Request $request, ProductCatalogReader $reader): Response
    {
        $filters = $request->validate([
            'connection' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'stock' => ['nullable', 'in:available,unavailable,unknown'],
            'image' => ['nullable', 'in:registered,missing'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Inertia::render('products/index', $reader->listing(
            isset($filters['connection']) ? (int) $filters['connection'] : null,
            trim($filters['q'] ?? ''),
            $filters['stock'] ?? '',
            $filters['image'] ?? '',
        ));
    }

    public function show(Request $request, ProductCatalogReader $reader, int $product): Response
    {
        $filters = $request->validate(['connection' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('products/show', $reader->detail(
            isset($filters['connection']) ? (int) $filters['connection'] : null,
            $product,
        ));
    }
}
