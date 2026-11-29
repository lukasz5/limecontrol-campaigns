<?php
// SPDX-License-Identifier: GPL-2.0-or-later
foreach (['Translations', 'SeriesLabels', 'SeriesCsv'] as $class) {
    require __DIR__ . '/../LimeControlCampaigns/src/' . $class . '.php';
}

$base = ['year' => 2028, 'previous_year' => 2027, 'name' => "Zbiórka; 2028, \"Wiosna\"",
    'stage' => 'ex_post', 'metric' => 'survey', 'indicator' => ' =2+2', 'unit' => 'percent',
    'value' => 100 / 3, 'state' => 'ok', 'delta' => -2.25, 'delta_state' => 'ok'];
foreach (['pl', 'en', 'de'] as $lang) {
    $t = static function ($key) use ($lang) { return LccTranslations::get($lang, $key); };
    $out = fopen('php://temp', 'w+b');
    $actual = ['metric' => 'actual', 'indicator' => '', 'unit' => 'EUR', 'value' => '0.00',
        'delta' => null, 'delta_state' => 'unavailable'] + $base;
    LccSeriesCsv::write($out, ['rows' => [$base, $actual]], $lang, $t);
    rewind($out);
    if (fread($out, 3) !== "\xEF\xBB\xBF") {
        throw new RuntimeException('Missing UTF-8 BOM');
    }
    $read = static function () use ($out, $lang) {
        return fgetcsv($out, 0, $lang === 'en' ? ',' : ';', '"', '');
    };
    $headers = $read();
    $survey = $read();
    $cost = $read();
    $decimal = $lang === 'en' ? '.' : ',';
    if (count($headers) !== 12 || $headers[4] !== $t('metric_name') || count($survey) !== count($headers)
        || $survey[1] !== $base['name'] || $survey[4] !== "' =2+2" || $survey[5] !== '33'.$decimal.'333333'
        || $survey[9] !== '-2'.$decimal.'25' || $survey[10] !== $t('unit_pp')
        || $cost[5] !== '0'.$decimal.'00' || $cost[6] !== 'EUR' || $cost[9] !== ''
        || $cost[11] !== $t('series_state_unavailable') || $read() !== false) {
        throw new RuntimeException('CSV round trip failed in ' . $lang);
    }
    fclose($out);
}
echo "PASS PL/EN/DE CSV decimal numbers, signed changes, missing costs, zero, quoted titles and spreadsheet text.\n";
