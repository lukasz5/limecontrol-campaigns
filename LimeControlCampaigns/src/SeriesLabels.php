<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Plain-text labels shared by the series view and its exports. */
final class LccSeriesLabels
{
    public static function stage($stage, $t)
    {
        return $t($stage === 'total' ? 'edition_totals' : $stage);
    }

    public static function metric($metric, $t)
    {
        $keys = ['survey' => 'edition_survey', 'register' => 'register_rate',
            'planned' => 'planned_cost', 'actual' => 'actual_cost'];
        return $t($keys[$metric]);
    }

    public static function state($state, $t)
    {
        return $t('series_state_' . $state);
    }

    public static function unit($unit, $t, $delta = false)
    {
        if ($unit === 'percent') {
            return $delta ? $t('unit_pp') : '%';
        }
        return $unit === 'per_day' ? $t('unit_per_day') : $unit;
    }

    public static function number($value, $unit, $lang, $delta = false)
    {
        if ($value === null) {
            return '';
        }
        $decimal = $lang === 'en' ? '.' : ',';
        $group = ['en' => ',', 'de' => '.', 'pl' => ' '][$lang] ?? ',';
        if ($unit === 'percent' || $unit === 'per_day') {
            $value = round($value, 2);
            $number = rtrim(rtrim(number_format($value, 2, $decimal, $group), '0'), $decimal);
        } else {
            // The ledger sums in integer cents. Preserve its exact decimal string.
            $parts = explode('.', (string) $value, 2);
            $number = preg_replace('/\B(?=(\d{3})+(?!\d))/', $group, $parts[0])
                . $decimal . str_pad($parts[1] ?? '', 2, '0');
        }
        return ($delta && $value > 0 ? '+' : '') . $number;
    }

    public static function value($value, $unit, $lang, $t, $delta = false)
    {
        return $value === null ? '—'
            : self::number($value, $unit, $lang, $delta) . ' ' . self::unit($unit, $t, $delta);
    }
}
