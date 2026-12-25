<?php

declare(strict_types=1);

use App\Services\ShiftReview;

require dirname(__DIR__) . '/app/Services/ShiftReview.php';

date_default_timezone_set('Europe/London');
foreach ([
    ['2026-03-29 00:00', '2026-03-29 04:00', 180],
    ['2026-10-25 00:00', '2026-10-25 04:00', 300],
    ['2026-12-10 22:00', '2026-12-11 06:00', 480],
] as [$start, $end, $minutes]) {
    $shift = ['starts_at' => $start, 'ends_at' => $end, 'hourly_amount' => 12.25, 'multiplier' => 1.5];
    if (ShiftReview::minutes($start, $end) !== $minutes
        || ShiftReview::cost($shift) !== round(12.25 * 1.5 * $minutes / 60, 2)) {
        throw new RuntimeException('Shift duration or estimate incorrect on ' . $start);
    }
    $shift['hourly_amount'] = null;
    if (ShiftReview::cost($shift) !== null) {
        throw new RuntimeException('Unknown pay rate was treated as known.');
    }
}
echo "Shift duration and cost checks passed.\n";
