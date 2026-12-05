<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Turns a header list + rows into CSV, Excel or PDF downloads.
 * $columns: [key => ['label' => .., 'type' => text|int|money|date]]; $rows: list of arrays keyed by column key.
 * Group rows (['_group' => label]) and subtotal rows (['_subtotal' => label, ...]) are supported.
 */
class Exporter
{
    public static function download(string $format, string $filename, string $title, array $columns, iterable $rows,
        ?array $totals = null, array $meta = [])
    {
        return match ($format) {
            'csv' => static::csv($filename, $columns, $rows, $totals),
            'xlsx' => static::xlsx($filename, $title, $columns, $rows, $totals, $meta),
            'pdf' => static::pdf($filename, $title, $columns, $rows, $totals, $meta),
            default => abort(400, 'Unknown export format'),
        };
    }

    protected static function cell(array $col, mixed $v): mixed
    {
        if ($v === null) {
            return '';
        }

        return match ($col['type'] ?? 'text') {
            'money' => round((float) $v, 2),
            'int' => (int) $v,
            'pct' => round((float) $v, 1),
            default => is_bool($v) ? ($v ? 'Yes' : 'No') : (string) $v,
        };
    }

    protected static function line(array $columns, array $row): array
    {
        if (isset($row['_group'])) {
            return [$row['_group']];
        }

        return array_map(fn ($k) => static::cell($columns[$k], $row[$k] ?? null), array_keys($columns));
    }

    public static function csv(string $filename, array $columns, iterable $rows, ?array $totals): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows, $totals) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens accents correctly
            fputcsv($out, array_column($columns, 'label'));
            foreach ($rows as $row) {
                fputcsv($out, static::line($columns, $row));
            }
            if ($totals) {
                fputcsv($out, static::line($columns, $totals));
            }
            fclose($out);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function xlsx(string $filename, string $title, array $columns, iterable $rows, ?array $totals, array $meta): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $title), 0, 31) ?: 'Report');
        $r = 1;
        $sheet->setCellValue([1, $r++], Settings::get('library_name').' — '.$title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        foreach ($meta as $m) {
            $sheet->setCellValue([1, $r++], $m);
        }
        $r++;
        $headerRow = $r;
        $c = 1;
        foreach ($columns as $col) {
            $sheet->setCellValue([$c++, $r], $col['label']);
        }
        $last = count($columns);
        $range = fn ($row) => 'A'.$row.':'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($last).$row;
        $sheet->getStyle($range($headerRow))->getFont()->setBold(true);
        $sheet->getStyle($range($headerRow))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E8EDF5');
        $r++;
        foreach ($rows as $row) {
            $vals = static::line($columns, $row);
            foreach ($vals as $i => $v) {
                $sheet->setCellValueExplicit([$i + 1, $r], $v, is_int($v) || is_float($v)
                    ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            if (isset($row['_group']) || isset($row['_subtotal'])) {
                $sheet->getStyle($range($r))->getFont()->setBold(true);
            }
            $r++;
        }
        if ($totals) {
            foreach (static::line($columns, $totals) as $i => $v) {
                $sheet->setCellValue([$i + 1, $r], $v);
            }
            $sheet->getStyle($range($r))->getFont()->setBold(true);
        }
        $i = 1;
        foreach ($columns as $col) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i++);
            if (($col['type'] ?? '') === 'money') {
                $sheet->getStyle("{$letter}".($headerRow + 1).":{$letter}{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $sheet->getColumnDimension($letter)->setAutoSize(true);
        }
        $sheet->freezePane('A'.($headerRow + 1));

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function pdf(string $filename, string $title, array $columns, iterable $rows, ?array $totals, array $meta)
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $pdf = Pdf::loadView('reports.pdf', compact('title', 'columns', 'rows', 'totals', 'meta'))
            ->setPaper('a4', count($columns) > 6 ? 'landscape' : 'portrait');

        return $pdf->download($filename.'.pdf');
    }
}
