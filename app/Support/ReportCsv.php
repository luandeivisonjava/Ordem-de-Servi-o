<?php

namespace App\Support;

class ReportCsv
{
    public static function safe(string $value): string
    {
        // Spreadsheet applications may ignore whitespace/control characters before a formula.
        return preg_match('/^[\s\x00-\x20\x{FEFF}]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'".$value : $value;
    }

    public static function write($stream, array $values): void
    {
        fputcsv($stream, array_map(fn ($value) => self::safe((string) $value), $values), ';', '"', '', "\r\n");
    }

    public static function stream(ReportTable|ReportSnapshot $table): void
    {
        $stream = fopen('php://output', 'wb');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ($table->metrics as $label => $value) {
            self::write($stream, [$label, $value]);
        }
        foreach ($table->charts as $title => $rows) {
            self::write($stream, [$title, 'Valor']);
            foreach ($rows as $row) {
                self::write($stream, [$row['label'], $row['display'] ?? $row['value']]);
            }
        }
        self::write($stream, array_column($table->columns, 0));
        // Query Builder lazy() uses bounded 500-row chunks; joins avoid relation queries.
        foreach ($table instanceof ReportSnapshot ? $table->rows() : ReportRows::iterate($table) as $row) {
            $values = [];
            foreach ($table->columns as $key => $column) {
                $values[] = ReportTable::cell($row, $key, $column);
            }
            self::write($stream, $values);
        }
        fclose($stream);
    }
}
