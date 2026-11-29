<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccSeriesCsv
{
    public static function write($out, array $series, $lang, callable $t)
    {
        $delimiter = $lang === 'en' ? ',' : ';';
        $write = static function (array $row) use ($out, $delimiter) {
            fputcsv($out, $row, $delimiter, '"', '');
        };
        fwrite($out, "\xEF\xBB\xBF");
        $write(array_map($t, ['series_year', 'series_edition', 'stage', 'edition_measure', 'metric_name',
            'series_value', 'series_unit', 'series_value_state', 'series_previous_year', 'series_delta',
            'series_delta_unit', 'series_delta_state']));
        foreach ($series['rows'] as $row) {
            $write([
                $row['year'], self::cellText($row['name']), LccSeriesLabels::stage($row['stage'], $t),
                LccSeriesLabels::metric($row['metric'], $t), self::cellText($row['indicator'] ?? ''),
                self::numeric($row['value'], $row['metric'], $lang), LccSeriesLabels::unit($row['unit'], $t),
                LccSeriesLabels::state($row['state'], $t), $row['previous_year'],
                self::numeric($row['delta'], $row['metric'], $lang), LccSeriesLabels::unit($row['unit'], $t, true),
                LccSeriesLabels::state($row['delta_state'], $t),
            ]);
        }
    }

    private static function cellText($value)
    {
        // A title entered by a coordinator must stay text when opened in a spreadsheet.
        return preg_match('/^(?:[\t\r\n]|[\s\p{Z}\p{Cf}]*[=+@\-])/u', $value) ? "'" . $value : $value;
    }

    private static function numeric($value, $metric, $lang)
    {
        if ($value === null) {
            return '';
        }
        // Monetary values arrive as exact decimal strings. Ratios retain six decimal places for reuse.
        $number = in_array($metric, ['actual', 'planned'], true) ? (string) $value
            : rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        return $lang === 'en' ? $number : str_replace('.', ',', $number);
    }
}
