<?php
// SPDX-License-Identifier: GPL-2.0-or-later
require __DIR__ . '/../LimeControlCampaigns/src/Calendar.php';
require __DIR__ . '/../LimeControlCampaigns/src/PlannerController.php';

function checkValue($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException(json_encode(['expected' => $expected, 'actual' => $actual]));
    }
}

$events = [
    ['id' => 1, 'kind' => 'event', 'start_date' => '2024-02-28', 'due_date' => '2024-03-02'],
    ['id' => 2, 'kind' => 'task', 'start_date' => '2024-01-01', 'due_date' => '2024-02-29'],
    ['id' => 3, 'kind' => 'event', 'start_date' => '2024-03-04', 'due_date' => null],
];
$february = LccCalendar::days(LccCalendar::month('2024-02'), $events);
$march = LccCalendar::days(LccCalendar::month('2024-03'), $events);
checkValue([28, 29], array_keys($february));
checkValue([1, 2], array_column($february[29], 'id'));
checkValue([1, 2, 4], array_keys($march));
checkValue([3], array_column($march[4], 'id'));

$figures = [
    ['planned_cost' => '0.20', 'actual_cost' => '0.40'],
    ['planned_cost' => '0.10', 'actual_cost' => null],
    ['planned_cost' => '0.00', 'actual_cost' => '0.00'],
];
checkValue(['planned' => '0.30', 'actual' => '0.40', 'difference' => '-0.10', 'unknown' => 1],
    LccPlannerController::budget($figures));
echo "Calendar boundaries and budget precision passed.\n";
