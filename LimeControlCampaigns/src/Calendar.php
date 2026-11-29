<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccCalendar
{
    public static function month($value)
    {
        if ($value === null || $value === '') {
            return new DateTimeImmutable('first day of this month midnight');
        }
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $value)) {
            throw new CHttpException(400);
        }
        return new DateTimeImmutable($value . '-01');
    }

    /** Events cover their date range. Tasks appear on the day they are due. */
    public static function days(DateTimeImmutable $month, array $entries)
    {
        $first = $month->format('Y-m-01');
        $last = $month->format('Y-m-t');
        $days = [];
        foreach ($entries as $entry) {
            $isEvent = $entry['kind'] === 'event';
            $start = $isEvent ? $entry['start_date'] : $entry['due_date'];
            $end = $isEvent ? ($entry['due_date'] ?: $start) : $start;
            if ($end < $first || $start > $last) {
                continue;
            }
            $from = (int) substr(max($first, $start), -2);
            $to = (int) substr(min($last, $end), -2);
            for ($day = $from; $day <= $to; ++$day) {
                $days[$day][] = $entry;
            }
        }
        return $days;
    }
}
