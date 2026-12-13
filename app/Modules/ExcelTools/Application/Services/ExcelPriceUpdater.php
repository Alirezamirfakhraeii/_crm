<?php

declare(strict_types=1);

namespace App\Modules\ExcelTools\Application\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

final class ExcelPriceUpdater
{
    public function process(
        UploadedFile $rawFile,
        UploadedFile $referenceFile1,
        UploadedFile $referenceFile2
    ): string {
        $priceMap = array_replace(
            $this->buildPriceMap($referenceFile1),
            $this->buildPriceMap($referenceFile2)
        );

        if ($priceMap === []) {
            throw new RuntimeException(
                'در فایل‌های مرجع هیچ کد و قیمت معتبری پیدا نشد.'
            );
        }

        $spreadsheet = IOFactory::load(
            $rawFile->getPathname()
        );

        $tempPath = null;

        try {
            $sheet = $spreadsheet->getActiveSheet();

            $highestColumn = $sheet->getHighestColumn();
            $highestRow = $sheet->getHighestRow();

            $header = $sheet->rangeToArray(
                "A1:{$highestColumn}1",
                null,
                true,
                false
            )[0];

            $codeIndex = $this->findColumnIndex(
                $header,
                'code'
            );

            $priceIndex = $this->findColumnIndex(
                $header,
                'price'
            );

            if ($codeIndex === null || $priceIndex === null) {
                throw new RuntimeException(
                    'در فایل اصلی ستون code یا price پیدا نشد.'
                );
            }

            $codeColumn = $codeIndex + 1;
            $priceColumn = $priceIndex + 1;

            $updatedCount = 0;
            $notFoundCount = 0;

            for ($row = 2; $row <= $highestRow; $row++) {
                $code = trim(
                    (string) $sheet
                        ->getCell([$codeColumn, $row])
                        ->getValue()
                );

                if ($code === '') {
                    continue;
                }

                if (isset($priceMap[$code])) {
                    $sheet->setCellValue(
                        [$priceColumn, $row],
                        $priceMap[$code]
                    );

                    $updatedCount++;
                } else {
                    $notFoundCount++;
                }
            }

            $directory = storage_path(
                'app/private/excel-tools'
            );

            File::ensureDirectoryExists(
                $directory,
                0750
            );

            $tempPath = $directory
                . DIRECTORY_SEPARATOR
                . Str::uuid()->toString()
                . '.xlsx';

            $writer = IOFactory::createWriter(
                $spreadsheet,
                'Xlsx'
            );

            $writer->save($tempPath);

            Log::info('Excel prices updated successfully.', [
                'updated_count' => $updatedCount,
                'not_found_count' => $notFoundCount,
            ]);

            return $tempPath;

        } catch (Throwable $exception) {
            if ($tempPath !== null && is_file($tempPath)) {
                File::delete($tempPath);
            }

            throw $exception;

        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function buildPriceMap(
        UploadedFile $file
    ): array {
        $reader = IOFactory::createReaderForFile(
            $file->getPathname()
        );

        $reader->setReadDataOnly(true);

        $spreadsheet = $reader->load(
            $file->getPathname()
        );

        try {
            $data = $spreadsheet
                ->getSheet(0)
                ->toArray(null, true, false);

            if ($data === []) {
                return [];
            }

            $header = $data[0];

            $codeIndex = $this->findColumnIndex(
                $header,
                'code'
            );

            $priceIndex = $this->findColumnIndex(
                $header,
                'price'
            );

            if ($codeIndex === null || $priceIndex === null) {
                return [];
            }

            $priceMap = [];

            foreach ($data as $rowIndex => $row) {
                if ($rowIndex === 0) {
                    continue;
                }

                $code = trim(
                    (string) ($row[$codeIndex] ?? '')
                );

                $price = $row[$priceIndex] ?? null;

                if (
                    $code !== ''
                    && $price !== null
                    && $price !== ''
                ) {
                    $priceMap[$code] = $price;
                }
            }

            return $priceMap;

        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    private function findColumnIndex(
        array $header,
        string $columnName
    ): ?int {
        foreach ($header as $index => $value) {
            if (
                mb_strtolower(trim((string) $value))
                === mb_strtolower(trim($columnName))
            ) {
                return (int) $index;
            }
        }

        return null;
    }
}
