<?php

namespace App\Services;

use App\Models\PayrollPolicy;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class PayrollCycleService
{
    /**
     * Number of calendar days in Gregorian month (Y, M): 28, 29, 30, or 31.
     */
    public function daysInMonth(int $year, int $month): int
    {
        return CarbonImmutable::create($year, $month, 1)->daysInMonth;
    }

    /**
     * Clamp a configured day-of-month anchor to the actual last day of (Y, M).
     */
    public function clampDay(int $day, int $year, int $month): int
    {
        return min($day, $this->daysInMonth($year, $month));
    }

    /**
     * Validate cycle configuration invariants.
     *
     * @throws InvalidArgumentException
     */
    public function assertValidCycleConfig(string $cycleType, ?int $cutoff1EndDay, ?int $cutoff2EndDay): void
    {
        if (! in_array($cycleType, [PayrollPolicy::CYCLE_MONTHLY, PayrollPolicy::CYCLE_BIMONTHLY], true)) {
            throw new InvalidArgumentException("Unsupported payroll cycle type: {$cycleType}");
        }

        if ($cycleType === PayrollPolicy::CYCLE_BIMONTHLY) {
            if ($cutoff1EndDay === null || $cutoff1EndDay < 1 || $cutoff1EndDay > 27) {
                throw new InvalidArgumentException(
                    'First cut-off end day must be between 1 and 27 so the second cut-off remains non-empty in 28-day February.'
                );
            }
            if ($cutoff2EndDay === null || $cutoff2EndDay <= $cutoff1EndDay || $cutoff2EndDay > 31) {
                throw new InvalidArgumentException(
                    'Second cut-off end day must be strictly greater than the first cut-off end day and at most 31.'
                );
            }
        }
    }

    /**
     * Resolve a single payroll period for (year, month) and optional cutoff sequence.
     *
     * @return array{
     *     year: int,
     *     month: int,
     *     cycle_type: string,
     *     cutoff_sequence: int,
     *     label: string,
     *     period_start: string,
     *     period_end: string,
     *     total_days: int,
     *     clamped: bool,
     *     clamped_note: ?string,
     *     pay_date: string
     * }
     */
    public function resolvePeriod(
        string $cycleType,
        int $year,
        int $month,
        int $cutoffSequence = 0,
        ?int $cutoff1EndDay = null,
        ?int $cutoff2EndDay = null,
        ?int $payDay1 = null,
        ?int $payDay2 = null
    ): array {
        $this->assertValidCycleConfig($cycleType, $cutoff1EndDay, $cutoff2EndDay);

        $daysInMonth = $this->daysInMonth($year, $month);
        $monthLabel = CarbonImmutable::create($year, $month, 1)->format('F Y');

        if ($cycleType === PayrollPolicy::CYCLE_MONTHLY) {
            $start = CarbonImmutable::create($year, $month, 1);
            $end = CarbonImmutable::create($year, $month, $daysInMonth);
            $payDate = $this->resolvePayDate($end, $payDay1);

            return [
                'year' => $year,
                'month' => $month,
                'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
                'cutoff_sequence' => 0,
                'label' => $monthLabel,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'total_days' => (int) $start->diffInDays($end) + 1,
                'clamped' => false,
                'clamped_note' => null,
                'pay_date' => $payDate->toDateString(),
            ];
        }

        if (! in_array($cutoffSequence, [1, 2], true)) {
            throw new InvalidArgumentException('Bi-monthly cutoff_sequence must be 1 or 2.');
        }

        $d1 = (int) $cutoff1EndDay;
        $d2 = (int) $cutoff2EndDay;

        if ($cutoffSequence === 1) {
            $prevYear = $month === 1 ? $year - 1 : $year;
            $prevMonth = $month === 1 ? 12 : $month - 1;
            $prevDaysInMonth = $this->daysInMonth($prevYear, $prevMonth);
            $prevEnd2Day = min($d2, $prevDaysInMonth);
            $prevEnd2 = CarbonImmutable::create($prevYear, $prevMonth, $prevEnd2Day);

            $start = $prevEnd2->addDay();
            $endDay = min($d1, $daysInMonth);
            $end = CarbonImmutable::create($year, $month, $endDay);
            $payDate = $this->resolvePayDate($end, $payDay1);

            $prevClamped = $d2 > $prevDaysInMonth;
            $clampedNote = $prevClamped
                ? "Previous cut-off clamped {$d2} -> {$prevEnd2Day} in " . $prevEnd2->format('M Y')
                : null;

            return [
                'year' => $year,
                'month' => $month,
                'cycle_type' => PayrollPolicy::CYCLE_BIMONTHLY,
                'cutoff_sequence' => 1,
                'label' => "{$monthLabel} — Cut-Off 1",
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'total_days' => (int) $start->diffInDays($end) + 1,
                'clamped' => false,
                'clamped_note' => $clampedNote,
                'pay_date' => $payDate->toDateString(),
            ];
        }

        // Period 2
        $startDay = min($d1, $daysInMonth) + 1;
        $endDay = min($d2, $daysInMonth);
        $start = CarbonImmutable::create($year, $month, $startDay);
        $end = CarbonImmutable::create($year, $month, $endDay);
        $payDate = $this->resolvePayDate($end, $payDay2);

        $isClamped = $d2 > $daysInMonth;
        $clampedNote = $isClamped
            ? "Clamped {$d2} -> {$endDay} (" . $end->format('M Y') . " has {$daysInMonth} days)"
            : null;

        return [
            'year' => $year,
            'month' => $month,
            'cycle_type' => PayrollPolicy::CYCLE_BIMONTHLY,
            'cutoff_sequence' => 2,
            'label' => "{$monthLabel} — Cut-Off 2",
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'total_days' => (int) $start->diffInDays($end) + 1,
            'clamped' => $isClamped,
            'clamped_note' => $clampedNote,
            'pay_date' => $payDate->toDateString(),
        ];
    }

    /**
     * Resolve periods for a single month (1 period for monthly, 2 for bi-monthly).
     *
     * @return array<int, array<string, mixed>>
     */
    public function resolveMonthPeriods(
        string $cycleType,
        int $year,
        int $month,
        ?int $cutoff1EndDay = null,
        ?int $cutoff2EndDay = null,
        ?int $payDay1 = null,
        ?int $payDay2 = null
    ): array {
        $this->assertValidCycleConfig($cycleType, $cutoff1EndDay, $cutoff2EndDay);

        if ($cycleType === PayrollPolicy::CYCLE_MONTHLY) {
            return [
                $this->resolvePeriod($cycleType, $year, $month, 0, null, null, $payDay1, null),
            ];
        }

        return [
            $this->resolvePeriod($cycleType, $year, $month, 1, $cutoff1EndDay, $cutoff2EndDay, $payDay1, $payDay2),
            $this->resolvePeriod($cycleType, $year, $month, 2, $cutoff1EndDay, $cutoff2EndDay, $payDay1, $payDay2),
        ];
    }

    /**
     * Generate a full 12-month preview of all periods for a given year (or a single month if $month is set).
     *
     * @return array<int, array<string, mixed>>
     */
    public function previewPeriods(
        string $cycleType,
        int $year,
        ?int $month = null,
        ?int $cutoff1EndDay = null,
        ?int $cutoff2EndDay = null,
        ?int $payDay1 = null,
        ?int $payDay2 = null
    ): array {
        $this->assertValidCycleConfig($cycleType, $cutoff1EndDay, $cutoff2EndDay);

        $months = $month !== null ? [$month] : range(1, 12);
        $periods = [];

        foreach ($months as $m) {
            foreach ($this->resolveMonthPeriods($cycleType, $year, $m, $cutoff1EndDay, $cutoff2EndDay, $payDay1, $payDay2) as $period) {
                $periods[] = $period;
            }
        }

        return $periods;
    }

    /**
     * Resolve default pay date: if payDay is set, clamp to month end on or after period_end; otherwise period_end + 5 days.
     */
    private function resolvePayDate(CarbonImmutable $periodEnd, ?int $payDay): CarbonImmutable
    {
        if ($payDay === null) {
            return $periodEnd->addDays(5);
        }

        $candidateDay = $this->clampDay($payDay, $periodEnd->year, $periodEnd->month);
        $candidate = CarbonImmutable::create($periodEnd->year, $periodEnd->month, $candidateDay);

        if ($candidate->lt($periodEnd)) {
            $nextMonth = $periodEnd->addMonthNoOverflow();
            $nextDay = $this->clampDay($payDay, $nextMonth->year, $nextMonth->month);
            return CarbonImmutable::create($nextMonth->year, $nextMonth->month, $nextDay);
        }

        return $candidate;
    }
}
