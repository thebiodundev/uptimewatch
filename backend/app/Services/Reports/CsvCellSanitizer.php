<?php

namespace App\Services\Reports;

class CsvCellSanitizer
{
    /**
     * Neutralize spreadsheet formula injection (CWE-1236) in CSV cells.
     *
     * Any string value starting with =, +, -, @, tab, or CR (even after leading spaces)
     * is prefixed with a single quote so Excel / LibreOffice / Google Sheets treat it as plain text.
     */
    public static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $stringValue = (string) $value;
        if ($stringValue === '') {
            return '';
        }

        // Strip ASCII NUL bytes
        $stringValue = str_replace("\0", '', $stringValue);

        // Check first character AND first non-space character for formula triggers
        $firstChar = $stringValue[0];
        $trimmedLeft = ltrim($stringValue, " \t\r\n");
        $firstNonWhitespace = $trimmedLeft !== '' ? $trimmedLeft[0] : '';

        $dangerousPrefixes = ['=', '+', '-', '@', "\t", "\r"];

        if (
            in_array($firstChar, $dangerousPrefixes, true)
            || ($firstNonWhitespace !== '' && in_array($firstNonWhitespace, ['=', '+', '-', '@'], true))
        ) {
            return "'".$stringValue;
        }

        return $stringValue;
    }

    /**
     * @param  array<int, mixed>  $row
     * @return array<int, string>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(self::sanitizeCell(...), $row);
    }

    public static function safeFilename(string $baseName, string $extension): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9._-]+/', '-', trim($baseName)) ?? 'report';
        $slug = trim($slug, '.-_');
        if ($slug === '') {
            $slug = 'uptimewatch-report';
        }

        $cleanExtension = preg_replace('/[^a-zA-Z0-9]+/', '', $extension) ?: 'csv';

        return strtolower(substr($slug, 0, 80)).'.'.strtolower($cleanExtension);
    }
}
