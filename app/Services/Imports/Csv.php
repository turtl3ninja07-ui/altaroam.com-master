<?php

namespace App\Services\Imports;

/** Small CSV helpers: UTF-8 with BOM for Excel on export, delimiter sniffing + BOM stripping on import. */
class Csv
{
    public const BOM = "\xEF\xBB\xBF";

    /**
     * Header row + data rows → list of associative rows (header => value).
     *
     * @return list<array<string, string>>
     */
    public static function rows(string $body): array
    {
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? $body;
        if (! mb_check_encoding($body, 'UTF-8')) {
            // Excel "CSV" saved in the Windows Greek code page
            $converted = @iconv('Windows-1253', 'UTF-8//IGNORE', $body);
            $body = $converted !== false ? $converted : $body;
        }
        $firstLine = strtok($body, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : (substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',');

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $body);
        rewind($handle);
        $headers = null;
        $rows = [];
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                continue;
            }
            if ($headers === null) {
                $headers = array_map(fn ($h) => trim((string) $h), $cells);

                continue;
            }
            $row = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $row[$header] = self::unescapeCell((string) ($cells[$i] ?? ''));
                }
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /** @param  list<list<scalar|null>>  $rows */
    public static function build(array $headers, iterable $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, self::BOM);
        fputcsv($handle, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn ($v) => self::escapeCell($v), $row), ',', '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * CSV/formula injection: a text cell starting with = + - @ (or tab / CR) is run
     * as a formula by Excel/Sheets. Such cells get a leading apostrophe; plain
     * numbers ("-12.5") are left alone. unescapeCell() undoes it on re-import.
     */
    public static function escapeCell(mixed $value): string
    {
        $value = $value === null ? '' : (string) $value;

        return $value !== '' && preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }

    public static function unescapeCell(string $value): string
    {
        return preg_match("/^'[=+\\-@\\t\\r]/", $value) && ! is_numeric(substr($value, 1)) ? substr($value, 1) : $value;
    }
}
