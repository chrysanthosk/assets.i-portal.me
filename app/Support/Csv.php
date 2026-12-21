<?php

namespace App\Support;

class Csv
{
    /**
     * A value opening with = + - @ (or tab/CR) would run as a formula when the CSV is
     * opened in Excel or Sheets; a leading apostrophe keeps it plain text.
     */
    public static function text(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    public static function number(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /**
     * A whole file as a string, with a byte order mark so Excel reads Greek correctly.
     *
     * @param  array<int, array<int, string|null>>  $rows
     */
    public static function file(array $rows): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\u{FEFF}");
        foreach ($rows as $row) {
            fputcsv($out, $row, escape: '');
        }
        rewind($out);
        $content = stream_get_contents($out);
        fclose($out);

        return $content;
    }
}
