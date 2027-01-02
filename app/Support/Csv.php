<?php

namespace App\Support;

use Illuminate\Http\Response;

/** Tables to open in Excel: UTF-8 with a mark, and ";" between cells, as Portuguese versions expect. */
class Csv
{
    /** @param iterable<array<int, scalar|null>> $rows */
    public static function download(string $name, array $head, iterable $rows): Response
    {
        $file = fopen('php://temp', 'r+');
        foreach ([$head, ...$rows] as $row) {
            fputcsv($file, array_map(self::cell(...), $row), ';', '"', '');
        }
        rewind($file);

        return response("\xEF\xBB\xBF".stream_get_contents($file), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"$name-".now()->format('Y-m-d').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** A name such as "=HYPERLINK(...)" must stay text, not become a formula. */
    private static function cell(mixed $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'$value" : (string) $value;
    }
}
