<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Http\Controllers;

use App\Modules\Inventory\Application\Actions\ListInventoryAction;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class InventoryPageController
{
    public function __invoke(Request $request, ListInventoryAction $action): Response
    {
        $validated = $request->validate([
            'connection' => ['nullable', 'integer', 'min:1'],
            'warehouse' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return Inertia::render('inventory/index', $action->execute(
            isset($validated['connection']) ? (int) $validated['connection'] : null,
            isset($validated['warehouse']) ? (int) $validated['warehouse'] : null,
            trim($validated['q'] ?? ''),
        ));
    }
}
