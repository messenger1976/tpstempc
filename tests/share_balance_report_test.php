<?php
/**
 * Member Share Balance report: as-of balance math (net CR - DR, split into
 * shares / paid-up / deposit with decimals kept), filters, sorting, summary.
 * No database.
 *
 *   php tests/share_balance_report_test.php
 */
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');
require APPPATH . 'helpers/share_bb_helper.php';

$failures = 0;
function check($label, $condition) {
    global $failures;
    echo ($condition ? "ok  " : "FAIL ") . $label . "\n";
    if (!$condition) {
        $failures++;
    }
}

$members = array(
    '0|2005-00177' => (object) array('PID' => 0, 'member_id' => '2005-00177', 'firstname' => 'DOMINGA', 'middlename' => '', 'lastname' => 'ABANGAN', 'status' => 1, 'none_member' => 0),
    '60|2022-00457' => (object) array('PID' => 60, 'member_id' => '2022-00457', 'firstname' => 'JOHN RAY', 'middlename' => '', 'lastname' => 'AUXTERO', 'status' => 1, 'none_member' => 0),
    '7|2013-00326' => (object) array('PID' => 7, 'member_id' => '2013-00326', 'firstname' => 'EULOGIO', 'middlename' => '', 'lastname' => 'ABESIA', 'status' => 1, 'none_member' => 0),
    '9|1999-00001' => (object) array('PID' => 9, 'member_id' => '1999-00001', 'firstname' => 'OLD', 'middlename' => '', 'lastname' => 'MEMBER', 'status' => 2, 'none_member' => 0),
    '8|1999-00002' => (object) array('PID' => 8, 'member_id' => '1999-00002', 'firstname' => 'ZERO', 'middlename' => '', 'lastname' => 'BALANCE', 'status' => 1, 'none_member' => 0),
);

// Ledger balances as of a date: net CR - DR (a void is a DR/CR pair that nets out).
$ledger = array(
    array('PID' => 0, 'member_id' => '2005-00177', 'balance' => 296.09, 'last_trans' => '2024-12-31 08:00:00'),
    array('PID' => 60, 'member_id' => '2022-00457', 'balance' => 0.80 + 500, 'last_trans' => '2025-01-14 08:00:00'),
    array('PID' => 7, 'member_id' => '2013-00326', 'balance' => 82.61 + 1000, 'last_trans' => '2025-01-22 08:00:00'),
    array('PID' => 9, 'member_id' => '1999-00001', 'balance' => 250, 'last_trans' => '2025-01-01 08:00:00'),
    array('PID' => 8, 'member_id' => '1999-00002', 'balance' => 500 - 500, 'last_trans' => '2025-02-01 08:00:00'),
);

$r = share_balance_asof_rows($ledger, $members, 500, array('hide_zero' => true));
$rows = $r['rows'];
$s = $r['summary'];
$by = array();
foreach ($rows as $x) {
    $by[$x['member_id']] = $x;
}

check('PID 0 member kept', isset($by['2005-00177']) && $by['2005-00177']['PID'] == 0);
check('296.09 -> 0 shares, deposit 296.09', $by['2005-00177']['shares'] === 0 && abs($by['2005-00177']['deposit'] - 296.09) < 0.001 && abs($by['2005-00177']['paid_up']) < 0.001);
check('500.80 -> 1 share, paid-up 500, deposit 0.80', $by['2022-00457']['shares'] === 1 && abs($by['2022-00457']['paid_up'] - 500) < 0.001 && abs($by['2022-00457']['deposit'] - 0.80) < 0.001);
check('1082.61 -> 2 shares, paid-up 1000, deposit 82.61', $by['2013-00326']['shares'] === 2 && abs($by['2013-00326']['paid_up'] - 1000) < 0.001 && abs($by['2013-00326']['deposit'] - 82.61) < 0.001);
check('total = paid-up + deposit', abs($by['2013-00326']['total'] - 1082.61) < 0.001);
check('inactive hidden by default', !isset($by['1999-00001']) && $s['inactive_hidden'] === 1);
check('zero balance hidden when hide_zero', !isset($by['1999-00002']) && $s['zero_hidden'] === 1);
check('summary members = 3', $s['members'] === 3);
check('summary shares = 3', $s['shares'] === 3);
check('summary paid-up = 1500', abs($s['paid_up'] - 1500) < 0.001);
check('summary deposit = 296.09 + 0.80 + 82.61', abs($s['deposit'] - 379.50) < 0.001);
check('summary total = paid-up + deposit', abs($s['total'] - ($s['paid_up'] + $s['deposit'])) < 0.001);
check('members with shares = 2, deposit only = 1', $s['members_with_shares'] === 2 && $s['members_deposit_only'] === 1);
check('sorted by name (ABANGAN, ABESIA, AUXTERO)', $rows[0]['member_id'] === '2005-00177' && $rows[1]['member_id'] === '2013-00326' && $rows[2]['member_id'] === '2022-00457');
check('name displayed LAST, FIRST', $by['2005-00177']['name'] === 'ABANGAN, DOMINGA');

$r2 = share_balance_asof_rows($ledger, $members, 500, array('hide_zero' => false, 'include_inactive' => true, 'sort' => 'id'));
check('include inactive + show zero -> 5 rows', count($r2['rows']) === 5);
check('sorted by member id', $r2['rows'][0]['member_id'] === '1999-00001' && $r2['rows'][1]['member_id'] === '1999-00002');
check('inactive flagged', $r2['rows'][0]['inactive'] === true);

// Beginning balance only (as of 2024-12-31): all deposits, no shares.
$bb = array();
for ($i = 0; $i < 3; $i++) {
    $bb[] = array('PID' => 100 + $i, 'member_id' => 'BB-' . $i, 'balance' => 100.10 + $i, 'last_trans' => '2024-12-31 08:00:00');
}
$rb = share_balance_asof_rows($bb, array(), 500, array('hide_zero' => true));
check('BB-only: 0 shares', $rb['summary']['shares'] === 0 && abs($rb['summary']['paid_up']) < 0.001);
check('BB-only: deposit equals total', abs($rb['summary']['deposit'] - $rb['summary']['total']) < 0.001);
check('unknown member labelled', $rb['rows'][0]['name'] === '(member record not found)');

// Void pair nets out: CR 500 + DR 500 = 0 -> hidden.
$rv = share_balance_asof_rows(array(array('PID' => 1, 'member_id' => 'V', 'balance' => 0.0)), array(), 500, array('hide_zero' => true));
check('voided balance nets to zero and is hidden', count($rv['rows']) === 0);

// Negative ledger balance is reported, not split into negative shares.
$rn = share_balance_asof_rows(array(array('PID' => 1, 'member_id' => 'N', 'balance' => -50)), array(), 500, array('hide_zero' => true));
check('negative balance counted', $rn['summary']['negative_members'] === 1 && $rn['rows'][0]['shares'] === 0);

// Same split math as share_bb_split_amount.
$sp = share_bb_split_amount(7967, 500);
check('split 7967 -> 15 shares + 467', $sp[0] === 15 && abs($sp[2] - 467) < 0.001);
$sp = share_bb_split_amount(0.25, 500);
check('split 0.25 keeps decimals', $sp[0] === 0 && abs($sp[2] - 0.25) < 0.001);

// Report views must not call count() on rows.
foreach (array('views/report/share/share_list_balance.php', 'views/report/share/print/share_list_balance_print.php') as $v) {
    check("$v has no count(", strpos(file_get_contents(APPPATH . $v), 'count(') === false);
}

echo $failures ? "\n$failures FAILED\n" : "\nALL PASSED\n";
exit($failures ? 1 : 0);
