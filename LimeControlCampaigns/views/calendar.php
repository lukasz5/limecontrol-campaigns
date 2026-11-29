<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$calendarCopy = [
    'pl' => ['Styczeń Luty Marzec Kwiecień Maj Czerwiec Lipiec Sierpień Wrzesień Październik Listopad Grudzień',
        'Pn Wt Śr Cz Pt Sb Nd', 'Poprzedni miesiąc', 'Następny miesiąc', 'Bieżący miesiąc', 'Kalendarz', 'Pozostałe wpisy'],
    'en' => ['January February March April May June July August September October November December',
        'Mon Tue Wed Thu Fri Sat Sun', 'Previous month', 'Next month', 'Current month', 'Calendar', 'More entries'],
    'de' => ['Januar Februar März April Mai Juni Juli August September Oktober November Dezember',
        'Mo Di Mi Do Fr Sa So', 'Vorheriger Monat', 'Nächster Monat', 'Aktueller Monat', 'Kalender', 'Weitere Einträge'],
][$baseLanguage];
[$months, $weekdays, $previousLabel, $nextLabel, $currentLabel, $calendarLabel, $moreLabel] = $calendarCopy;
$monthTitle = explode(' ', $months)[(int) $month->format('n') - 1] . ' ' . $month->format('Y');
$monthUrl = static function ($date) use ($location, $campaignId) {
    return $location(['campaign' => $campaignId, 'month' => $date->format('Y-m')], 'calendar');
};
$days = LccCalendar::days($month, $entries);
$startOffset = (int) $month->format('N') - 1;
$lastDay = (int) $month->format('t');
$today = date('Y-m-d');
?>
<section class="lc-month" id="calendar" aria-label="<?= $h($calendarLabel) ?>">
    <div class="lc-month-nav">
        <h3 id="month-title"><?= $h($monthTitle) ?></h3>
        <div>
            <?php if ($month->format('Y-m') > '1000-01'): ?>
                <a href="<?= $h($monthUrl($month->modify('-1 month'))) ?>" aria-label="<?= $h($previousLabel) ?>">←</a>
            <?php endif; ?>
            <a href="<?= $h($monthUrl(new DateTimeImmutable('now'))) ?>"><?= $h($currentLabel) ?></a>
            <?php if ($month->format('Y-m') < '9999-12'): ?>
                <a href="<?= $h($monthUrl($month->modify('+1 month'))) ?>" aria-label="<?= $h($nextLabel) ?>">→</a>
            <?php endif; ?>
        </div>
    </div>
    <table class="lc-calendar" aria-labelledby="month-title">
        <thead><tr><?php foreach (explode(' ', $weekdays) as $weekday): ?><th scope="col"><?= $h($weekday) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php for ($week = 0; $week * 7 - $startOffset < $lastDay; ++$week): ?>
            <tr><?php for ($col = 0; $col < 7; ++$col):
                $day = 1 + $week * 7 + $col - $startOffset;
                if ($day < 1 || $day > $lastDay): ?><td></td><?php continue; endif;
                $isoDate = $month->format('Y-m-') . sprintf('%02d', $day);
                $items = $days[$day] ?? []; ?>
                <td><time datetime="<?= $h($isoDate) ?>"<?= $today === $isoDate ? ' aria-current="date"' : '' ?>><?= $day ?></time>
                    <?php foreach (array_slice($items, 0, 2) as $item):
                        $text = trim(($item['event_time'] ?? '') . ' ' . $item['title']); ?>
                        <a href="#entry-<?= (int) $item['id'] ?>" title="<?= $h($text) ?>"><span><?= $h($text) ?></span></a>
                    <?php endforeach; ?>
                    <?php if (count($items) > 2): ?><a href="#entry-<?= (int) $items[2]['id'] ?>" aria-label="<?= $h($moreLabel) ?>">+<?= count($items) - 2 ?></a><?php endif; ?>
                </td>
            <?php endfor; ?></tr>
        <?php endfor; ?>
        </tbody>
    </table>
</section>
