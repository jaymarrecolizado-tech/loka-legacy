<?php
require_once dirname(__DIR__, 2) . '/public_html/includes/request_on_behalf.php';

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

expect('self always allowed', canFileOnBehalfOf(1, 10, 1, 10), true);
expect('same department allowed', canFileOnBehalfOf(4, 10, 4, 22), true);
expect('other department blocked', canFileOnBehalfOf(4, 10, 9, 22), false);
expect('missing actor dept blocked', canFileOnBehalfOf(null, 10, 4, 22), false);
expect('missing target dept blocked', canFileOnBehalfOf(4, 10, 0, 22), false);
expect('zero ids blocked', canFileOnBehalfOf(4, 0, 4, 22), false);

$self = (object) ['user_id' => 10, 'created_by_user_id' => null];
expect('null created_by is not on-behalf', requestIsFiledOnBehalf($self), false);
expect('null created_by owner matches', isRequestRequesterOrFiler($self, 10), true);
expect('null created_by stranger no', isRequestRequesterOrFiler($self, 11), false);

$same = (object) ['user_id' => 10, 'created_by_user_id' => 10];
expect('same ids not on-behalf', requestIsFiledOnBehalf($same), false);

$behalf = (object) [
    'user_id' => 22,
    'created_by_user_id' => 10,
    'requested_driver_user_id' => 22,
    'assigned_driver_user_id' => 0,
];
expect('a!=b is on-behalf', requestIsFiledOnBehalf($behalf), true);
expect('filer can act', isRequestRequesterOrFiler($behalf, 10), true);
expect('requester can act', isRequestRequesterOrFiler($behalf, 22), true);
expect('stranger cannot act', isRequestRequesterOrFiler($behalf, 99), false);
expect('driver requester on-behalf is driver', requestRequesterIsDriver($behalf), true);
expect('driver requester not passenger', requestRequesterIsPassenger($behalf), false);
expect('driver on-behalf count companions only', requestPassengerTotal(2, true), 2);
expect('staff on-behalf count +1', requestPassengerTotal(2, false), 3);
expect('zero companions driver', requestPassengerTotal(0, true), 0);

$staffBehalf = (object) [
    'user_id' => 22,
    'created_by_user_id' => 10,
    'requested_driver_user_id' => 40,
];
expect('staff requester is passenger', requestRequesterIsPassenger($staffBehalf), true);

expect(
    'sql uses both columns',
    requestOwnerOrFilerSql('r'),
    '(r.user_id = ? OR r.created_by_user_id = ?)'
);

expect(
    'filter drops requester id',
    filterCompanionPassengerIds(['22', '33', '  ', '22', 'Guest Name'], 22),
    ['33', 'Guest Name']
);
expect(
    'filter keeps guests and others',
    filterCompanionPassengerIds([22, '44', 'Ana Cruz'], 22),
    ['44', 'Ana Cruz']
);

$create = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/create.php');
$index = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/index.php');
$edit = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/edit.php');
$cancel = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/cancel.php');
$view = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/view.php');
$print = file_get_contents(dirname(__DIR__, 2) . '/public_html/pages/requests/print.php');
$functions = file_get_contents(dirname(__DIR__, 2) . '/public_html/includes/functions.php');

expect('create has on_behalf_of field', str_contains($create, 'name="on_behalf_of"'), true);
expect('create stores created_by_user_id', str_contains($create, "'created_by_user_id'"), true);
expect(
    'create JS declares requestForm once',
    preg_match_all('/\bconst requestForm\b/', $create),
    1
);
expect('create JS keeps destination add button', str_contains($create, 'id="addDestinationBtn"'), true);
expect('create JS still initializes DestinationManager', str_contains($create, 'new DestinationManager()'), true);

if (!preg_match('/<script>(.*)<\/script>/s', $create, $scriptMatch)) {
    fwrite(STDERR, "FAIL create page has no script block\n");
    $failed++;
} else {
    $js = preg_replace('/<\?(?:=|php).*?\?>/s', '0', $scriptMatch[1]);
    $tmpJs = tempnam(sys_get_temp_dir(), 'loka_create_');
    $tmpJsFile = $tmpJs . '.js';
    rename($tmpJs, $tmpJsFile);
    file_put_contents($tmpJsFile, $js);
    $nodeOut = [];
    $nodeCode = 0;
    exec('node --check ' . escapeshellarg($tmpJsFile) . ' 2>&1', $nodeOut, $nodeCode);
    @unlink($tmpJsFile);
    expect('create page JS parses', $nodeCode, 0);
    if ($nodeCode !== 0) {
        fwrite(STDERR, implode("\n", $nodeOut) . "\n");
    }
}
expect('index lists filer trips', str_contains($index, 'requestOwnerOrFilerSql'), true);
expect('edit allows filer', str_contains($edit, 'isRequestRequesterOrFiler'), true);
expect('cancel allows filer', str_contains($cancel, 'isRequestRequesterOrFiler'), true);
expect('view allows filer', str_contains($view, 'isRequestRequesterOrFiler'), true);
expect('print shows filed by', str_contains($print, 'created_by_name'), true);
expect('functions include helper', str_contains($functions, 'request_on_behalf.php'), true);
expect('count uses on-behalf driver rule', str_contains($functions, 'requestIsFiledOnBehalf'), true);

if ($failed > 0) {
    fwrite(STDERR, "{$failed} failed\n");
    exit(1);
}
echo "all passed\n";
