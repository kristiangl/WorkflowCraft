<?php

namespace App\Services\Payroll;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * PAYG withholding for Australian residents, from the ATO's Schedule 1 statement of formulas (NAT 1004): the weekly
 * formula y = a × x − b, where x is weekly earnings in whole dollars plus 99 cents and y is rounded to the nearest dollar.
 * Fortnights and other whole numbers of weeks use the weekly amount times the weeks; months use the ATO's 3/13 rule.
 * Foreign residents, Medicare variations and study loans aren't calculated: the pay run takes the tax entered instead,
 * and a per-person extra amount covers loans and upward variations.
 */
final class PaygWithholding
{
    /**
     * Weekly coefficients by the first day of the financial year they apply to: [earnings less than, a, b], the last
     * band open-ended. Add a year here when the ATO publishes new formulas, usually in June.
     */
    public const COEFFICIENTS = [
        '2026-07-01' => [
            'threshold' => [[362, '0', '0'], [538, '0.1500', '54.3462'], [673, '0.2500', '108.2135'], [721, '0.1700', '54.3473'], [865, '0.1790', '60.8377'],
                [1282, '0.3227', '185.1935'], [2596, '0.3200', '181.7319'], [3653, '0.3900', '363.4627'], [null, '0.4700', '655.7704']],
            'no_threshold' => [[188, '0.1500', '0.1500'], [371, '0.2084', '11.0185'], [515, '0.1790', '0.1066'], [932, '0.3227', '74.1674'],
                [2246, '0.3200', '71.6508'], [3303, '0.3900', '228.8816'], [null, '0.4700', '493.1893']],
        ],
    ];

    /**
     * Tax to withhold from a pay, or null with the reason when it has to be entered by hand.
     *
     * @return array{amount: ?string, basis: string}
     */
    public function calculate(string $gross, int $days, bool $threshold, bool $resident, string $extraPerWeek, string $paymentDate): array
    {
        if (! $resident) {
            return ['amount' => null, 'basis' => 'Foreign resident: enter the tax to withhold'];
        }
        $year = $this->year($paymentDate);
        if (! $year) {
            return ['amount' => null, 'basis' => 'No ATO tax tables for a payment on '.CarbonImmutable::parse($paymentDate)->format('j M Y').': enter the tax to withhold'];
        }
        $scale = self::COEFFICIENTS[$year][$threshold ? 'threshold' : 'no_threshold'];
        $gross = BigDecimal::of($gross);
        $extra = BigDecimal::of($extraPerWeek);

        if ($days % 7 === 0) {
            $weeks = intdiv($days, 7);
            $tax = BigDecimal::of($this->weekly($gross->dividedBy($weeks, 6, RoundingMode::Down), $scale))->multipliedBy($weeks)->plus($extra->multipliedBy($weeks));
            $how = $weeks === 1 ? 'weekly' : ($weeks === 2 ? 'fortnightly' : $weeks.'-weekly');
        } elseif ($days >= 28 && $days <= 31) {
            // A monthly pay ending in 33 cents is treated as one cent more, so a third of a quarter converts exactly.
            if ($gross->getFractionalPart() === '33') {
                $gross = $gross->plus('0.01');
            }
            $weekly = $this->weekly($gross->multipliedBy(3)->dividedBy(13, 6, RoundingMode::Down), $scale);
            $tax = BigDecimal::of($weekly)->multipliedBy(13)->dividedBy(3, 0, RoundingMode::HalfUp)->plus($extra->multipliedBy(13)->dividedBy(3, 2, RoundingMode::HalfUp));
            $how = 'monthly';
        } else {
            $weekly = $this->weekly($gross->multipliedBy(7)->dividedBy($days, 6, RoundingMode::Down), $scale);
            $tax = BigDecimal::of($weekly)->multipliedBy($days)->dividedBy(7, 0, RoundingMode::HalfUp)->plus($extra->multipliedBy($days)->dividedBy(7, 2, RoundingMode::HalfUp));
            $how = $days.'-day';
        }
        $tax = BigDecimal::min($tax, $gross)->toScale(2, RoundingMode::HalfUp);

        return ['amount' => (string) $tax, 'basis' => 'ATO Schedule 1 '.substr($year, 0, 4).'–'.substr((string) ((int) substr($year, 0, 4) + 1), 2).', '.$how.', '
            .($threshold ? 'tax-free threshold claimed' : 'no tax-free threshold').($extra->isPositive() ? ', plus $'.$extra->toScale(2).' a week extra' : '')];
    }

    /** The weekly amount, rounded to the nearest dollar. */
    private function weekly(BigDecimal $earnings, array $scale): string
    {
        $x = BigDecimal::of($earnings->toScale(0, RoundingMode::Down))->plus('0.99');
        foreach ($scale as [$below, $a, $b]) {
            if ($below === null || $x->isLessThan($below)) {
                $y = $x->multipliedBy($a)->minus($b);

                return $y->isNegative() ? '0' : (string) $y->toScale(0, RoundingMode::HalfUp);
            }
        }

        return '0';
    }

    private function year(string $paymentDate): ?string
    {
        $date = CarbonImmutable::parse($paymentDate);
        $start = ($date->month >= 7 ? $date->year : $date->year - 1).'-07-01';

        return isset(self::COEFFICIENTS[$start]) ? $start : null;
    }
}
