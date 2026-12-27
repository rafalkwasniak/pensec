<?php

namespace App\Services;

use App\Support\FindingGroups;
use App\Support\Severity;

/**
 * Decides what the repair guide is asked for, and in how many requests.
 *
 * The plan is stored with the document: steps are keyed by a problem's number,
 * so the numbers must not move when the grouping rules change later.
 *
 * @phpstan-type Plan array{kinds: list<list<int>>, asked: int}
 */
class RepairPlan
{
    /** Repair blocks in one answer: well inside the token cap and the job's time. */
    private const BATCH = 15;

    /** Requests one guide may take. What does not fit is named in the guide. */
    private const MAX_BATCHES = 8;

    /** Steps are asked for this many device types within one problem. */
    public const MAX_TYPES = 4;

    /**
     * @param  array<string, mixed>  $facts
     * @return Plan `kinds` holds every actionable problem as positions in
     *              $facts['findings']; steps are asked for the first `asked`
     */
    public static function of(array $facts): array
    {
        $kinds = array_values(array_filter(
            FindingGroups::of($facts['findings']),
            fn (array $kind): bool => Severity::actionable($facts['findings'][$kind[0]]['level']),
        ));

        $batches = self::batches($facts, $kinds, array_keys($kinds));
        $asked = array_sum(array_map(count(...), array_slice($batches, 0, self::MAX_BATCHES)));

        return ['kinds' => $kinds, 'asked' => $asked];
    }

    /**
     * The given problems, split into requests.
     *
     * @param  array<string, mixed>  $facts
     * @param  Plan  $plan
     * @param  list<int>  $numbers  1-based problem numbers
     * @return list<list<int>>
     */
    public static function requests(array $facts, array $plan, array $numbers): array
    {
        $positions = array_map(fn (int $number): int => $number - 1, $numbers);

        return array_map(
            fn (array $batch): array => array_map(fn (int $position): int => $position + 1, $batch),
            self::batches($facts, $plan['kinds'], $positions),
        );
    }

    /**
     * @param  Plan  $plan
     * @param  array<int, string>  $steps  by problem number
     * @return list<int> problems asked for that have no steps yet
     */
    public static function missing(array $plan, array $steps): array
    {
        return array_values(array_filter(
            $plan['asked'] > 0 ? range(1, $plan['asked']) : [],
            fn (int $number): bool => ! isset($steps[$number]),
        ));
    }

    /**
     * A problem found on several device types asks for several short sets of
     * steps, so it takes up twice the room.
     *
     * @param  array<string, mixed>  $facts
     * @param  list<list<int>>  $kinds
     * @param  list<int>  $positions
     * @return list<list<int>>
     */
    private static function batches(array $facts, array $kinds, array $positions): array
    {
        $batches = [];
        $used = self::BATCH;

        foreach ($positions as $position) {
            $size = count(FindingGroups::devices($facts, $kinds[$position])) > 1 ? 2 : 1;

            if ($used + $size > self::BATCH) {
                $batches[] = [];
                $used = 0;
            }

            $batches[array_key_last($batches)][] = $position;
            $used += $size;
        }

        return $batches;
    }
}
