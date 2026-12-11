<?php
require_once dirname(__DIR__, 2) . '/public_html/includes/trip_ticket_days.php';

$failed = 0;
function expect($label, $got, $want): void
{
    global $failed;
    if ($got !== $want) {
        fwrite(STDERR, "FAIL {$label}: got " . var_export($got, true) . " want " . var_export($want, true) . "\n");
        $failed++;
        return;
    }
    echo "ok {$label}\n";
}

$same = (object) [
    'req_id' => 10,
    'request_start' => '2026-11-10 08:00:00',
    'request_end' => '2026-11-10 17:00:00',
    'start_date' => '2026-11-10 08:15:00',
    'end_date' => '2026-11-10 16:40:00',
    'destination' => 'Isabela',
    'purpose' => 'Workshop',
    'start_mileage' => 100,
    'end_mileage' => 180,
    'all_people' => [['name' => 'Nardo Lim', 'role' => 'Driver']],
];
$sameRows = tripTicketDailyRows($same);
expect('same-day count', count($sameRows), 1);
expect('same-day kind', $sameRows[0]->day_kind, 'same_day');
expect('same-day date', $sameRows[0]->day_date, '2026-11-10');
expect('same-day dep', $sameRows[0]->departure_time, '08:15');
expect('same-day arr', $sameRows[0]->arrival_time, '16:40');
expect('same-day dest', $sameRows[0]->destination, 'Isabela');
expect('same-day odo start', $sameRows[0]->start_mileage, 100);
expect('same-day odo end', $sameRows[0]->end_mileage, 180);

$multi = (object) [
    'req_id' => 20,
    'request_start' => '2026-11-10 07:00:00',
    'request_end' => '2026-11-15 18:00:00',
    'start_date' => '2026-11-10 07:26:00',
    'end_date' => '2026-11-15 17:05:00',
    'destination' => 'Isabela',
    'purpose' => 'Ferry ARD',
    'start_mileage' => 200,
    'end_mileage' => 900,
    'all_people' => [
        ['name' => 'Nardo Lim', 'role' => 'Driver'],
        ['name' => 'Jeoy Laverinto', 'role' => 'Passenger'],
    ],
];
$rows = tripTicketDailyRows($multi);
expect('multi count', count($rows), 6);
expect('d1 kind', $rows[0]->day_kind, 'first');
expect('d1 date', $rows[0]->day_date, '2026-11-10');
expect('d1 dep', $rows[0]->departure_time, '07:26');
expect('d1 arr blank', $rows[0]->arrival_time, '');
expect('d1 dest', $rows[0]->destination, 'Isabela');
expect('d1 purpose', $rows[0]->purpose, 'Ferry ARD');
expect('d1 origin', $rows[0]->origin, 'Regional Office No. II');
expect('d1 odo start', $rows[0]->start_mileage, 200);
expect('d1 odo end', $rows[0]->end_mileage, '');
expect('d1 people', count($rows[0]->all_people), 2);

expect('d2 kind', $rows[1]->day_kind, 'middle');
expect('d2 date', $rows[1]->day_date, '2026-11-11');
expect('d2 dest', $rows[1]->destination, 'Isabela');
expect('d2 remarks', $rows[1]->purpose, 'Still on requested location');
expect('d2 origin stays dest', $rows[1]->origin, 'Isabela');
expect('d2 dep blank', $rows[1]->departure_time, '');
expect('d2 arr blank', $rows[1]->arrival_time, '');

expect('d5 kind', $rows[4]->day_kind, 'middle');
expect('d5 date', $rows[4]->day_date, '2026-11-14');

$last = $rows[5];
expect('last kind', $last->day_kind, 'last');
expect('last date', $last->day_date, '2026-11-15');
expect('last dep blank', $last->departure_time, '');
expect('last arr', $last->arrival_time, '17:05');
expect('last dest', $last->destination, 'Regional Office No. II');
expect('last origin is dest', $last->origin, 'Isabela');
expect('last purpose', $last->purpose, 'Arrival / return to base');
expect('last odo start blank', $last->start_mileage, '');
expect('last odo end', $last->end_mileage, 900);

$clipped = tripTicketDailyRows($multi, '2026-11-12', '2026-11-13');
expect('clip count', count($clipped), 2);
expect('clip first is middle', $clipped[0]->day_kind, 'middle');
expect('clip first date', $clipped[0]->day_date, '2026-11-12');
expect('clip last date', $clipped[1]->day_date, '2026-11-13');
expect('clip has no dispatch', $clipped[0]->departure_time, '');
expect('clip has no arrival', $clipped[1]->arrival_time, '');

$overnight = tripTicketDailyRows((object) [
    'request_start' => '2026-11-10 22:00:00',
    'request_end' => '2026-11-11 06:00:00',
    'start_date' => '2026-11-10 22:10:00',
    'end_date' => '2026-11-11 05:40:00',
    'destination' => 'Isabela',
    'purpose' => 'Night run',
]);
expect('overnight count', count($overnight), 2);
expect('overnight first', $overnight[0]->day_kind, 'first');
expect('overnight last', $overnight[1]->day_kind, 'last');
expect('overnight no middle remarks', $overnight[0]->purpose, 'Night run');
expect('overnight last dest', $overnight[1]->destination, 'Regional Office No. II');

$long = (object) [
    'request_start' => '2026-01-01',
    'request_end' => '2026-02-20',
    'start_date' => '2026-01-01 08:00:00',
    'end_date' => '2026-02-20 17:00:00',
    'destination' => 'Far',
    'purpose' => 'Long',
];
$longRows = tripTicketDailyRows($long);
expect('long span stays one line', count($longRows), 1);
expect('long span kind', $longRows[0]->day_kind, 'same_day');

$expanded = tripTicketExpandTripsToDailyRows([$same, $multi]);
expect('expand concatenates', count($expanded), 7);

$groups = tripTicketGroupPrintRows($expanded);
expect('group count', count($groups), 2);
expect('same-day not merged', $groups[0]['merge_people'], false);
expect('same-day one day', count($groups[0]['days']), 1);
expect('multi people merged', $groups[1]['merge_people'], true);
expect('multi days in one group', count($groups[1]['days']), 6);
expect('multi people listed once', count($groups[1]['people']), 2);
expect('multi people driver', $groups[1]['people'][0]['name'], 'Nardo Lim');

$clippedGroups = tripTicketGroupPrintRows($clipped);
expect('clip still one group', count($clippedGroups), 1);
expect('clip merge people', $clippedGroups[0]['merge_people'], true);
expect('clip day span', count($clippedGroups[0]['days']), 2);

$workshop = (object) [
    'req_id' => 816,
    'request_start' => '2026-11-10 07:00:00',
    'request_end' => '2026-11-12 23:00:00',
    'start_date' => '2026-11-10 07:00:00',
    'end_date' => '2026-11-12 23:18:00',
    'destination' => 'Bauang, La Union',
    'purpose' => 'Workshop',
    'all_people' => [
        ['name' => 'Johny Batang C.', 'role' => 'Driver'],
        ['name' => 'Ronald S. Bariuan', 'role' => 'Passenger'],
        ['name' => 'Magdalena Gomez D.', 'role' => 'Passenger'],
        ['name' => 'Johny Batang C.', 'role' => 'Passenger'],
    ],
];
$mixed = tripTicketGroupPrintRows(tripTicketExpandTripsToDailyRows([
    (object) [
        'req_id' => 1,
        'request_start' => '2026-11-09 13:57:00',
        'request_end' => '2026-11-09 16:52:00',
        'start_date' => '2026-11-09 13:57:00',
        'end_date' => '2026-11-09 16:52:00',
        'destination' => 'Tuguegarao Suburb',
        'purpose' => 'Repair',
        'all_people' => [['name' => 'Nardo Lim', 'role' => 'Driver']],
    ],
    $workshop,
    (object) [
        'req_id' => 3,
        'request_start' => '2026-11-13 10:05:00',
        'request_end' => '2026-11-13 11:47:00',
        'start_date' => '2026-11-13 10:05:00',
        'end_date' => '2026-11-13 11:47:00',
        'destination' => 'Tuguegarao Suburb',
        'purpose' => 'Pick up RFQ',
        'all_people' => [['name' => 'Alvin Bermejo', 'role' => 'Driver']],
    ],
]));
expect('mixed group count', count($mixed), 3);
expect('nardo unmerged', $mixed[0]['merge_people'], false);
expect('workshop merged days', $mixed[1]['merge_people'] && count($mixed[1]['days']) === 3, true);
expect('workshop names once', count($mixed[1]['people']), 4);
expect('alvin unmerged', $mixed[2]['merge_people'], false);

$dropOff = (object) [
    'req_id' => 651,
    'request_start' => '2026-09-21 05:00:00',
    'request_end' => '2026-09-22 19:00:00',
    'start_date' => '2026-09-21 05:00:00',
    'end_date' => '2026-09-22 19:00:00',
    'destination' => 'LGU Claveria',
    'purpose' => 'Training',
    'all_people' => [
        ['name' => 'Nardo Lim', 'role' => 'Driver'],
        ['name' => 'Joyce Ann Urdillas', 'role' => 'Passenger'],
        ['name' => 'MOHAMADNOR USMAN G.', 'role' => 'Passenger'],
        ['name' => 'Jaymar Recolizado', 'role' => 'Passenger'],
    ],
];
$dropRows = tripTicketDailyRows($dropOff);
expect('drop-off still two days', count($dropRows), 2);
expect('outbound keeps Usman', count($dropRows[0]->all_people), 4);
expect('outbound Usman name', $dropRows[0]->all_people[2]['name'], 'MOHAMADNOR USMAN G.');
expect('return drops Usman', count($dropRows[1]->all_people), 3);
expect('return purpose', $dropRows[1]->purpose, 'Arrival / return to base');
$returnNames = array_column($dropRows[1]->all_people, 'name');
expect('return has driver', in_array('Nardo Lim', $returnNames, true), true);
expect('return has Joyce', in_array('Joyce Ann Urdillas', $returnNames, true), true);
expect('return has Jaymar', in_array('Jaymar Recolizado', $returnNames, true), true);
expect('return omits Usman', in_array('MOHAMADNOR USMAN G.', $returnNames, true), false);

$dropGroups = tripTicketGroupPrintRows($dropRows);
expect('drop-off splits return group', count($dropGroups), 2);
expect('outbound group days', count($dropGroups[0]['days']), 1);
expect('outbound group still has Usman', count($dropGroups[0]['people']), 4);
expect('return group days', count($dropGroups[1]['days']), 1);
expect('return group omits Usman', count($dropGroups[1]['people']), 3);

$sameWithUsman = tripTicketDailyRows((object) [
    'req_id' => 787,
    'request_start' => '2026-10-23 06:00:00',
    'request_end' => '2026-10-23 20:00:00',
    'start_date' => '2026-10-23 06:00:00',
    'end_date' => '2026-10-23 20:00:00',
    'destination' => 'Robinsons Tuguegarao -> DICT Regional Office 2',
    'purpose' => 'PSC XI',
    'all_people' => [
        ['name' => 'Danmark R. Jose', 'role' => 'Driver'],
        ['name' => 'MOHAMADNOR USMAN G.', 'role' => 'Passenger'],
        ['name' => 'Aries Guim', 'role' => 'Passenger'],
    ],
]);
expect('office-return hop splits', count($sameWithUsman), 2);
expect('outbound hop dest', $sameWithUsman[0]->destination, 'Robinsons Tuguegarao');
expect('outbound hop keeps Usman', count($sameWithUsman[0]->all_people), 3);
expect('return hop dest', $sameWithUsman[1]->destination, 'DICT Regional Office 2');
expect('return hop purpose', $sameWithUsman[1]->purpose, 'Arrival / return to base');
expect('return hop drops Usman', count($sameWithUsman[1]->all_people), 2);
$hopReturnNames = array_column($sameWithUsman[1]->all_people, 'name');
expect('return hop omits Usman', in_array('MOHAMADNOR USMAN G.', $hopReturnNames, true), false);
expect('return hop keeps Aries', in_array('Aries Guim', $hopReturnNames, true), true);

$otherUsman = tripTicketDailyRows((object) [
    'req_id' => 99,
    'request_start' => '2026-09-21 05:00:00',
    'request_end' => '2026-09-22 19:00:00',
    'start_date' => '2026-09-21 05:00:00',
    'end_date' => '2026-09-22 19:00:00',
    'destination' => 'Isabela',
    'purpose' => 'Training',
    'all_people' => [
        ['name' => 'Nardo Lim', 'role' => 'Driver'],
        ['name' => 'Nora Usman', 'role' => 'Passenger'],
    ],
]);
expect('other Usman stays on return', $otherUsman[1]->all_people[1]['name'], 'Nora Usman');

$missing = tripTicketDailyRows((object) ['destination' => 'X']);
expect('no dates', $missing, []);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
