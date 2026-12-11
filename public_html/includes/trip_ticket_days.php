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
function tripTicketDestinationHops(string $destination): array
{
    $parts = preg_split('/\s*->\s*/', trim($destination)) ?: [];
    $hops = [];
    foreach ($parts as $part) {
        $part = trim((string) $part);
        if ($part !== '' && $part !== '-') {
            $hops[] = $part;
        }
    }
    return $hops;
}

function tripTicketIsRegionalOfficeHop(string $dest): bool
{
    return str_contains(strtoupper($dest), 'REGIONAL OFFICE');
}

/**
 * @return array{0:string,1:string}|null outbound dest, return hop
 */
function tripTicketSplitReturnHop(string $destination): ?array
{
    $hops = tripTicketDestinationHops($destination);
    if (count($hops) < 2) {
        return null;
    }
    $last = $hops[count($hops) - 1];
    if (!tripTicketIsRegionalOfficeHop($last)) {
        return null;
    }
    array_pop($hops);
    return [implode(' -> ', $hops), $last];
}

function tripTicketDailyRows(object $trip, ?string $rangeFrom = null, ?string $rangeTo = null, string $returnLocation = 'Regional Office No. II'): array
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

    if ($span === 1 || $span > 45) {
        $ymd = $startDay->format('Y-m-d');
        $split = ($span === 1) ? tripTicketSplitReturnHop($destination) : null;
        if ($split !== null) {
            [$outbound, $returnHop] = $split;
            return [
                tripTicketBuildDayRow($trip, $ymd, 'first', $dispatchAt, '', $outbound, $purpose, $startMileage, '', $people, $returnHop),
                tripTicketBuildDayRow($trip, $ymd, 'last', '', $arrivalAt, $returnHop, 'Arrival / return to base', '', $endMileage, tripTicketPeopleForReturn($people), $returnHop),
            ];
        }
        return [tripTicketBuildDayRow($trip, $ymd, 'same_day', $dispatchAt, $arrivalAt, $destination, $purpose, $startMileage, $endMileage, $people, $returnLocation)];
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
        $dayPeople = $people;
        if ($kind === 'middle') {
            $why = 'Still on requested location';
        } elseif ($kind === 'last') {
            $dest = $returnLocation;
            $why = 'Arrival / return to base';
            $dayPeople = tripTicketPeopleForReturn($people);
        }
        $rows[] = tripTicketBuildDayRow($trip, $ymd, $kind, $dep, $arr, $dest, $why, $odoStart, $odoEnd, $dayPeople, $returnLocation);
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
function tripTicketExpandTripsToDailyRows(array $trips, ?string $rangeFrom = null, ?string $rangeTo = null, string $returnLocation = 'Regional Office No. II'): array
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

function tripTicketNormalizePersonName(string $name): string
{
    $name = strtoupper(trim($name));
    return preg_replace('/\s+/', ' ', $name) ?? $name;
}

/**
 * Passengers who stay at the destination are left off the last-day
 * "Arrival / return to base" (return to regional office) line.
 */
function tripTicketPersonOmittedOnReturn(array $person): bool
{
    if (($person['role'] ?? '') === 'Driver') {
        return false;
    }
    $name = tripTicketNormalizePersonName((string) ($person['name'] ?? ''));
    return $name !== '' && str_contains($name, 'MOHAMADNOR') && str_contains($name, 'USMAN');
}

/**
 * @param list<array> $people
 * @return list<array>
 */
function tripTicketPeopleForReturn(array $people): array
{
    $kept = [];
    foreach ($people as $person) {
        if (!tripTicketPersonOmittedOnReturn($person)) {
            $kept[] = $person;
        }
    }
    return $kept;
}

function tripTicketPeopleFingerprint(array $people): string
{
    $parts = [];
    foreach ($people as $person) {
        $parts[] = tripTicketNormalizePersonName((string) ($person['name'] ?? ''))
            . '|' . (string) ($person['role'] ?? '');
    }
    return implode(';', $parts);
}

/**
 * Group expanded daily rows so a multi-day request can print names once
 * (one cell spanning all of that request's day lines). Same-day trips
 * stay ungrouped so each person can keep a separate line. Last-day
 * return rows split off when the passenger list differs (drop-offs).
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
        $people = tripTicketPeopleList($row);
        $lastIdx = count($groups) - 1;
        if (
            $merge
            && $reqId !== null
            && $lastIdx >= 0
            && $groups[$lastIdx]['merge_people'] === true
            && ($groups[$lastIdx]['req_id'] ?? null) === $reqId
            && tripTicketPeopleFingerprint($groups[$lastIdx]['people']) === tripTicketPeopleFingerprint($people)
        ) {
            $groups[$lastIdx]['days'][] = $row;
            continue;
        }
        $groups[] = [
            'req_id' => $reqId,
            'merge_people' => $merge,
            'days' => [$row],
            'people' => $people,
        ];
    }
    return $groups;
}
