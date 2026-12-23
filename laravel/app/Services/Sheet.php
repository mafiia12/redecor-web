<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Downloads as Excel or CSV. Text that a visitor typed can never run as a formula. */
class Sheet
{
    /** @param iterable<int, array<string, mixed>> $rows */
    public static function download(iterable $rows, array $columns, string $name, string $format): StreamedResponse
    {
        $file = $name.'-'.now()->format('Ymd').'.'.$format;

        return $format === 'xlsx'
            ? response()->streamDownload(function () use ($rows, $columns) {
                $book = new Spreadsheet;
                $sheet = $book->getActiveSheet();
                foreach (array_values($columns) as $i => $label) {
                    $sheet->getCell([$i + 1, 1])->setValueExplicit($label, DataType::TYPE_STRING)->getStyle()->getFont()->setBold(true);
                    $sheet->getColumnDimensionByColumn($i + 1)->setWidth(20);
                }
                $n = 2;
                foreach ($rows as $row) {
                    foreach (array_keys($columns) as $i => $key) {
                        $v = $row[$key] ?? '';
                        $sheet->getCell([$i + 1, $n])->setValueExplicit($v, is_int($v) || is_float($v) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    }
                    $n++;
                }
                $sheet->freezePane('A2');
                (new Xlsx($book))->save('php://output');
            }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            : response()->streamDownload(function () use ($rows, $columns) {
                $out = fopen('php://output', 'wb');
                fwrite($out, "\xEF\xBB\xBF"); // Excel needs this to read Arabic.
                fputcsv($out, array_values($columns), escape: '');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($k) => self::safe($row[$k] ?? ''), array_keys($columns)), escape: '');
                }
            }, $file, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public static function safe(mixed $value): string
    {
        $text = is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value;

        return ! is_int($value) && ! is_float($value) && preg_match('/^[\s]*[=+\-@\t\r]/u', $text) ? "'".$text : $text;
    }
}
