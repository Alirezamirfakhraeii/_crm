<?php

declare(strict_types=1);

namespace App\Modules\ExcelTools\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ExcelTools\Application\Services\ExcelPriceUpdater;
use App\Modules\ExcelTools\Presentation\Http\Requests\ProcessExcelRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class ExcelUploadController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('excel-tools/index');
    }

    public function process(
        ProcessExcelRequest $request,
        ExcelPriceUpdater $updater
    ): BinaryFileResponse|JsonResponse {
        $file1 = $request->file('file1');
        $file2 = $request->file('file2');
        $file3 = $request->file('file3');

        if (
            ! $file1 instanceof UploadedFile
            || ! $file2 instanceof UploadedFile
            || ! $file3 instanceof UploadedFile
        ) {
            return response()->json([
                'message' => 'انتخاب هر سه فایل الزامی است.',
            ], 422);
        }

        try {
            $path = $updater->process(
                $file1,
                $file2,
                $file3
            );

            $filename = 'updated_prices_'
                . now()->format('Ymd_His')
                . '.xlsx';

            return response()
                ->download($path, $filename, [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control' => 'private, no-store',
                ])
                ->deleteFileAfterSend(true);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' =>
                    'پردازش فایل‌ها انجام نشد. لطفاً ساختار فایل‌های اکسل را بررسی کنید.',
            ], 500);
        }
    }
}
