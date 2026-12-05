<?php
/**
 * Expand a vehicle request into one trip-ticket line per calendar day
 * of the request window (first day = dispatch, middle = still on site,
 * last day = arrival / return). Same-day trips stay a single line.
 */

if (defined('TRIP_TICKET_DAYS_LOADED')) {
    return;
}
define('TRIP_TICKET_DAYS_LOADED', 1);

function tripTicketParseDay(?string $raw): ?DateTimeImmutable
{
    $raw = trim((string) $raw);
    if ($raw === '' || str_starts_with($raw, '0000-00-00')) {
        return null;
    }
    $tz = new DateTimeZone('Asia/Manila');
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $fmt) {
        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $raw, $tz);
        if ($dt instanceof DateTimeImmutable) {
            return $dt;
        }
    }
    try {
        return new DateTimeImmutable($raw, $tz);
    } catch (Exception $e) {
        return null;
    }
}

function tripTicketFormatClock(?string $raw): string
{
    $dt = tripTicketParseDay($raw);
    return $dt ? $dt->format('H:i') : '';
}

/**
 * @return list<object>
 */
function tripTicketDailyRows(object $trip, ?string $rangeFrom = null, ?string $rangeTo = null, string $returnLocation = 'Tuguegarao City'): array
{
    $windowStart = tripTicketParseDay($trip->request_start ?? $trip->start_datetime ?? $trip->start_date ?? null);
    $windowEnd = tripTicketParseDay($trip->request_end ?? $trip->end_datetime ?? $trip->end_date ?? null);
    if ($windowStart === null) {
        return [];
    }
    if ($windowEnd === null || $windowEnd < $windowStart) {
        $windowEnd = $windowStart;
    }

    $startDay = $windowStart->setTime(0, 0);
    $endDay = $windowEnd->setTime(0, 0);
    $span = (int) $startDay->diff($endDay)->format('%a') + 1;

    $dispatchAt = (string) ($trip->start_date ?? '');
    $arrivalAt = (string) ($trip->end_date ?? '');
    $destination = (string) ($trip->destination ?? '');
    $purpose = (string) ($trip->purpose ?? '');
    $people = is_array($trip->all_people ?? null) ? $trip->all_people : [];
    $startMileage = $trip->start_mileage ?? '';
    $endMileage = $trip->end_mileage ?? '';

    if ($span === 1) {
        return [tripTicketBuildDayRow($trip, $startDay->format('Y-m-d'), 'same_day', $dispatchAt, $arrivalAt, $destination, $purpose, $startMileage, $endMileage, $people, $returnLocation)];
    }

    // Very long windows stay one line so the printout does not explode.
    if ($span > 45) {
        return [tripTicketBuildDayRow($trip, $startDay->format('Y-m-d'), 'same_day', $dispatchAt, $arrivalAt, $destination, $purpose, $startMileage, $endMileage, $people, $returnLocation)];
    }

    $clipFrom = tripTicketParseDay($rangeFrom);
    $clipTo = tripTicketParseDay($rangeTo);
    if ($clipFrom !== null) {
        $clipFrom = $clipFrom->setTime(0, 0);
    }
    if ($clipTo !== null) {
        $clipTo = $clipTo->setTime(0, 0);
    }

    $rows = [];
    for ($day = $startDay; $day <= $endDay; $day = $day->modify('+1 day')) {
        if ($clipFrom !== null && $day < $clipFrom) {
            continue;
        }
        if ($clipTo !== null && $day > $clipTo) {
            continue;
        }
        $ymd = $day->format('Y-m-d');
        if ($day == $startDay) {
            $kind = 'first';
        } elseif ($day == $endDay) {
            $kind = 'last';
        } else {
            $kind = 'middle';
        }
        $dep = ($kind === 'first') ? $dispatchAt : '';
        $arr = ($kind === 'last') ? $arrivalAt : '';
        $dest = $destination;
        $why = $purpose;
        $odoStart = ($kind === 'first') ? $startMileage : '';
        $odoEnd = ($kind === 'last') ? $endMileage : '';
        if ($kind === 'middle') {
            $why = 'Still on requested location';
        } elseif ($kind === 'last') {
            $dest = $returnLocation;
            $why = 'Arrival / return to base';
        }
        $rows[] = tripTicketBuildDayRow($trip, $ymd, $kind, $dep, $arr, $dest, $why, $odoStart, $odoEnd, $people, $returnLocation);
    }
    return $rows;
}

function tripTicketBuildDayRow(
    object $trip,
    string $dayDate,
    string $kind,
    string $dispatchAt,
    string $arrivalAt,
    string $destination,
    string $purpose,
    mixed $startMileage,
    mixed $endMileage,
    array $people,
    string $returnLocation
): object {
    $row = clone $trip;
    $row->day_kind = $kind;
    $row->day_date = $dayDate;
    $row->departure_time = tripTicketFormatClock($dispatchAt);
    $row->arrival_time = tripTicketFormatClock($arrivalAt);
    $row->destination = $destination;
    $row->purpose = $purpose;
    $row->start_mileage = $startMileage;
    $row->end_mileage = $endMileage;
    $row->all_people = $people;
    $row->origin = ($kind === 'last') ? (string) ($trip->destination ?? '') : $returnLocation;
    if ($kind === 'middle') {
        $row->origin = (string) ($trip->destination ?? '');
    }
    if ($kind === 'same_day' || $kind === 'first') {
        $row->origin = $returnLocation;
    }
    return $row;
}

/**
 * @param list<object> $trips
 * @return list<object>
 */
function tripTicketExpandTripsToDailyRows(array $trips, ?string $rangeFrom = null, ?string $rangeTo = null, string $returnLocation = 'Tuguegarao City'): array
{
    $out = [];
    foreach ($trips as $trip) {
        foreach (tripTicketDailyRows($trip, $rangeFrom, $rangeTo, $returnLocation) as $row) {
            $out[] = $row;
        }
    }
    return $out;
}

function tripTicketPeopleList(object $row): array
{
    if (!empty($row->all_people) && is_array($row->all_people)) {
        return $row->all_people;
    }
    return [['name' => '', 'role' => 'Driver']];
}

/**
 * Group expanded daily rows so a multi-day request can print names once
 * (one cell spanning all of that request's day lines). Same-day trips
 * stay ungrouped so each person can keep a separate line.
 *
 * @param list<object> $rows
 * @return list<array{req_id:mixed, merge_people:bool, days:list<object>, people:list<array>}>
 */
function tripTicketGroupPrintRows(array $rows): array
{
    $groups = [];
    foreach ($rows as $row) {
        $kind = (string) ($row->day_kind ?? '');
        $merge = in_array($kind, ['first', 'middle', 'last'], true);
        $reqId = $row->req_id ?? null;
        $lastIdx = count($groups) - 1;
        if (
            $merge
            && $reqId !== null
            && $lastIdx >= 0
            && $groups[$lastIdx]['merge_people'] === true
            && ($groups[$lastIdx]['req_id'] ?? null) === $reqId
        ) {
            $groups[$lastIdx]['days'][] = $row;
            continue;
        }
        $groups[] = [
            'req_id' => $reqId,
            'merge_people' => $merge,
            'days' => [$row],
            'people' => tripTicketPeopleList($row),
        ];
    }
    return $groups;
}
