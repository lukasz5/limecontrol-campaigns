<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/series-pdf.php /path/to/limesurvey/vendor/autoload.php /tmp/series.pdf [pl|en|de]
if (count($argv) < 3) {
    fwrite(STDERR, "Pass LimeSurvey's Composer bootstrap and a PDF output path.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlCampaigns/src/SeriesLabels.php';
require __DIR__ . '/../LimeControlCampaigns/src/Translations.php';
require __DIR__ . '/../LimeControlCampaigns/src/SeriesPdf.php';
$lang = $argv[3] ?? 'pl';
$t = static function ($key) use ($lang) { return LccTranslations::get($lang, $key); };
$campaign = ['name' => 'Zbiórka elektroodpadów w Łodzi'];
$rows = [];
foreach (['total', 'ex_ante', 'mid_term', 'ex_post'] as $stage) {
    $metrics = $stage === 'total' ? ['planned', 'actual'] : ['survey', 'register', 'planned', 'actual'];
    foreach ($metrics as $metric) {
        for ($year = 2026; $year <= 2030; ++$year) {
            $id = count($rows) + 1;
            $row = ['id' => $id, 'name' => 'E' . str_pad($id, 3, '0', STR_PAD_LEFT) . ' · ' . $campaign['name'],
                'year' => $year, 'stage' => $stage, 'metric' => $metric,
                'state' => 'ok', 'delta_state' => $year === 2026 ? 'first' : 'ok',
                'unit' => 'PLN', 'value' => '12345.66', 'delta' => $year === 2026 ? null : '-34.78',
                'previous_year' => $year === 2026 ? null : $year - 1, 'indicator' => ''];
            if ($metric === 'survey') {
                $row['unit'] = 'percent';
                $row['indicator'] = 'Znajomość punktu zbiórki';
                $row['value'] = 65;
                $row['delta'] = $year === 2026 ? null : 3.5;
            } elseif ($metric === 'register') {
                $row['unit'] = 'per_day';
                $row['value'] = 3.75;
                $row['delta'] = $year === 2026 ? null : .75;
            } elseif ($metric === 'actual' && $year === 2030) {
                $row['state'] = 'pending';
                $row['delta_state'] = 'unavailable';
                $row['value'] = $row['delta'] = null;
            }
            if ($id === 8) {
                $row['name'] = 'E008 ' . str_repeat("\n", 80) . str_repeat('Ł', 90);
            }
            $rows[] = $row;
        }
    }
}
$bytes = LccSeriesPdf::render($campaign, ['rows' => $rows], $lang, $t);
if (substr($bytes, 0, 5) !== '%PDF-' || file_put_contents($argv[2], $bytes) !== strlen($bytes)) {
    throw new RuntimeException('Export failed.');
}
$p = proc_open(['pdftotext', '-layout', $argv[2], '-'], [1 => ['pipe', 'w']], $pipes);
$text = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($p) !== 0) { throw new RuntimeException('pdftotext is required for this test.'); }
$pages = array_filter(explode("\f", $text), 'trim');
if (count($pages) < 2 || substr_count($text, $campaign['name']) < count($pages)
    || strpos($text, 'Znajomość punktu zbiórki') === false || strpos($text, '65 %') === false) {
    throw new RuntimeException('Lost Unicode, data or pagination.');
}
foreach ($rows as $row) {
    $marker = explode(' ', $row['name'], 2)[0];
    if (substr_count($text, $marker) !== 1) { throw new RuntimeException('Missing or repeated row: ' . $marker); }
}
foreach ($pages as $index => $page) {
    if (strpos($page, $t('series_title')) === false || !preg_match('~\b' . ($index + 1) . '\s*/\s*' . count($pages) . '\b~', $page)
        || strpos($page, $t('series_year')) === false) { throw new RuntimeException('Missing page headings or number.'); }
}
echo 'PASS: ' . count($rows) . ' rows on ' . count($pages) . " pages ($lang).\n";
