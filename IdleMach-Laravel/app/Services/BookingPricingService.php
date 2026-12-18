<?php

namespace App\Services;

use App\Models\Machine;

class BookingPricingService
{
    /**
     * @return array{hours:float,hourly_rate:string,total_amount:string}
     */
    public function calculate(Machine $machine, float $durationHours): array
    {
        $hours = round($durationHours, 2);
        $rate = (string) $machine->hourly_rate;

        // Decimal-safe calculation using bcmul when available.
        $rateNorm = $this->normalizeMoney($rate);
        $hoursNorm = number_format($hours, 2, '.', '');

        if (function_exists('bcmul')) {
            // bcmul truncates to scale; compute at higher precision then round half up.
            $raw = bcmul($rateNorm, $hoursNorm, 6);
            $total = $this->roundMoneyHalfUp($raw, 2);
        } else {
            $total = number_format(((float) $rateNorm) * ((float) $hoursNorm), 2, '.', '');
        }

        return [
            'hours' => (float) $hoursNorm,
            'hourly_rate' => $rateNorm,
            'total_amount' => $total,
        ];
    }

    public function normalizeMoney(string|int|float $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    private function roundMoneyHalfUp(string $value, int $scale = 2): string
    {
        $sign = str_starts_with($value, '-') ? '-' : '';
        $v = ltrim($value, '+-');
        if (! str_contains($v, '.')) {
            $v .= '.0';
        }
        [$int, $frac] = array_pad(explode('.', $v, 2), 2, '');
        $frac = str_pad($frac, $scale + 1, '0');
        $keep = substr($frac, 0, $scale);
        $next = (int) substr($frac, $scale, 1);
        $base = $int.'.'.str_pad($keep, $scale, '0', STR_PAD_RIGHT);
        if ($next >= 5) {
            $increment = '0.'.str_pad('1', $scale, '0', STR_PAD_LEFT);
            if (function_exists('bcadd')) {
                $rounded = bcadd($base, $increment, $scale);
            } else {
                $rounded = number_format(((float) $base) + ((float) $increment), $scale, '.', '');
            }
        } else {
            $rounded = function_exists('bcadd') ? bcadd($base, '0', $scale) : number_format((float) $base, $scale, '.', '');
        }

        return $sign.$rounded;
    }
}