<?php

namespace Modules\Protocol\Services;

use Carbon\CarbonInterface;

final class ProtocolBillCalculator
{
    public function vehicle(float $totalKm, float $ratePerKm): array
    {
        $totalKm = round($totalKm, 2);

        return [
            'total_km' => number_format($totalKm, 2, '.', ''),
            'total_amount' => number_format(round($totalKm * $ratePerKm, 2), 2, '.', ''),
        ];
    }

    public function guestHouse(CarbonInterface $dateFrom, CarbonInterface $dateTo, float $ratePerDay): array
    {
        $billableDays = $dateFrom->diffInDays($dateTo) + 1;

        return [
            'billable_days' => $billableDays,
            'total_amount' => number_format(round($billableDays * $ratePerDay, 2), 2, '.', ''),
        ];
    }
}
