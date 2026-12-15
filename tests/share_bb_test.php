<?php
/**
 * Member share beginning balances: file parsing (xlsx grid / csv), amount
 * conversion (fmod, decimals kept), comment format, name comparison, the
 * share decimal fix and the 30300 share-account mapping. No database.
 *
 *   php tests/share_bb_test.php
 */
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');

require APPPATH . 'helpers/share_bb_helper.php';
require APPPATH . 'helpers/sl_comment_helper.php';
require APPPATH . 'helpers/cash_disbursement_sl_helper.php';

$failures = 0;
function check($label, $condition) {
    global $failures;
    if ($condition) {
        echo "ok  $label\n";
        return;
    }
    $failures++;
    echo "FAIL $label\n";
}

// ---- conversion -------------------------------------------------------
$s = share_bb_split_amount(296.09, 500);
check('296.09 -> 0 shares, remainder 296.09', $s[0] === 0 && abs($s[2] - 296.09) < 0.001);
$s = share_bb_split_amount(0.25, 500);
check('0.25 -> remainder 0.25 (not 0)', $s[0] === 0 && abs($s[2] - 0.25) < 0.001);
$s = share_bb_split_amount(500.80, 500);
check('500.80 -> 1 share + 0.80', $s[0] === 1 && abs($s[1] - 500) < 0.001 && abs($s[2] - 0.80) < 0.001);
$s = share_bb_split_amount(1000, 500);
check('1000 -> 2 shares + 0', $s[0] === 2 && abs($s[2]) < 0.001);
$s = share_bb_split_amount(1499.99, 500);
check('1499.99 -> 2 shares + 499.99', $s[0] === 2 && abs($s[2] - 499.99) < 0.001);
$s = share_bb_split_amount(7967, 500);
check('7967 -> 15 shares + 467', $s[0] === 15 && abs($s[2] - 467) < 0.001);
$s = share_bb_split_amount(497.384, 500);
check('497.384 rounds to 497.38', abs($s[2] - 497.38) < 0.001);
$s = share_bb_split_amount(100, 0);
check('zero cost -> all remainder', $s[0] === 0 && abs($s[2] - 100) < 0.001);

// controller fix: share.php / import.php get_share_from_amount
foreach (array('share', 'import') as $ctrl) {
    $src = file_get_contents(APPPATH . 'controllers/' . $ctrl . '.php');
    if (preg_match('/function get_share_from_amount\(\$dividend, \$divisor\) \{(.*?)\n    \}/s', $src, $m)) {
        $code = 'class T_' . $ctrl . ' { function get_share_from_amount($dividend, $divisor) {' . $m[1] . "\n} }";
        eval($code);
        $cls = 'T_' . $ctrl;
        $o = new $cls();
        $r = $o->get_share_from_amount(296.09, 500);
        check("$ctrl get_share_from_amount keeps decimals (296.09)", $r[0] === 0 && abs($r[1] - 296.09) < 0.001);
        $r = $o->get_share_from_amount(1250.75, 500);
        check("$ctrl get_share_from_amount 1250.75 -> 2 shares + 250.75", $r[0] === 2 && abs($r[1] - 250.75) < 0.001);
        $r = $o->get_share_from_amount(1000, 500);
        check("$ctrl get_share_from_amount 1000 -> 2 shares + 0", $r[0] === 2 && abs($r[1]) < 0.001);
    } else {
        check("$ctrl get_share_from_amount found", false);
    }
}

// ---- amounts ------------------------------------------------------------
check('parse 296.09', share_bb_parse_amount('296.09') === 296.09);
check('parse with comma and peso', share_bb_parse_amount(' 1,234.50 ') === 1234.5);
check('parse blank -> null', share_bb_parse_amount('') === NULL);
check('parse text -> false', share_bb_parse_amount('abc') === FALSE);
check('parse parentheses negative', share_bb_parse_amount('(5.00)') === -5.0);
check('parse float rounds', share_bb_parse_amount(497.3839999) === 497.38);

// ---- schedule layout ----------------------------------------------------
$grid = array(
    array('TALIBON PUBLIC SCHOOL TEACHERS & EMPLOYEES MULTI-PURPOSE COOPERATIVE'),
    array('PUROK1'),
    array(),
    array('SCHEDULE OF PAID-UP CAPITAL CONTRIBUTION, TREASURY SHARES & DEPOSIT ON SHARES CAPITAL'),
    array('December 31, 2024'),
    array(null, null, null, 100510.11),
    array(null, null, 0.004, 100510.114),
    array('NO', 'MEMBERS ID ', 'MEMBERS NAME', 'Adjusted Balance of  Deposit on Shares (12/31/2024)', '', 'ID NUMBER', 'FIRST NAME', 'LAST NAME'),
    array(),
    array(1, '', 'ABANGAN, DOMINGA', 296.09000000000015, '', '2005-00177', 'DOMINGA', 'ABANGAN'),
    array(2, '', 'CUIZON, DOLORES', 0.89, '', '2019-01-00001', 'DOLORES', 'CUIZON'),
    array(3, '', 'YLAYA, MA. JANECE', 471.7, '', '2025-00486', 'AIVE', 'YBAÑEZ'),
    array(4, '', 'BAD, AMOUNT', 'abc', '', '2000-00001', 'A', 'BAD'),
    array(null, null, null, 0),
    array('.', null, 'COOP SHARE (TREASURY SHARES)', 0),
    array(null, null, null, 100510.11),
);
$p = share_bb_extract_rows($grid);
check('schedule parsed', $p['ok'] === true);
check('schedule: 4 member rows (totals/treasury skipped)', count($p['rows']) === 4);
check('schedule: member id from ID NUMBER column', $p['rows'][0]['member_id'] === '2005-00177');
check('schedule: odd member id kept', $p['rows'][1]['member_id'] === '2019-01-00001');
check('schedule: amount rounded to 2 decimals', $p['rows'][0]['amount'] === 296.09);
check('schedule: invalid amount flagged', $p['rows'][3]['amount'] === FALSE);
check('schedule: row number is the sheet row', $p['rows'][0]['row_no'] === 10);
check('schedule: control total from title block', $p['sheet_total'] === 100510.11);
check('schedule: as-of text', $p['as_of_text'] === 'December 31, 2024');
check('schedule: sheet name kept', $p['rows'][2]['sheet_name'] === 'YLAYA, MA. JANECE');

$bad = share_bb_extract_rows(array(array('a', 'b'), array(1, 2)));
check('missing header -> error', $bad['ok'] === false && $bad['error'] !== '');
check('empty grid -> error', share_bb_extract_rows(array())['ok'] === false);

// ---- simple csv layout --------------------------------------------------
$tmp = tempnam(sys_get_temp_dir(), 'sbb') . '.csv';
file_put_contents($tmp, "\xEF\xBB\xBFmember_id,name,amount\n2005-00177,\"ABANGAN, DOMINGA\",296.09\n2003-00125,ABANGAN ROGELITO,\"1,125.81\"\n");
$g = share_bb_read_csv_grid($tmp);
$p2 = share_bb_extract_rows($g);
check('csv: parsed', $p2['ok'] === true && count($p2['rows']) === 2);
check('csv: BOM stripped, ids read', $p2['ok'] && $p2['rows'][0]['member_id'] === '2005-00177');
check('csv: quoted thousands parsed', $p2['ok'] && $p2['rows'][1]['amount'] === 1125.81);
@unlink($tmp);

// schedule saved as csv
$tmp = tempnam(sys_get_temp_dir(), 'sbb') . '.csv';
$fh = fopen($tmp, 'w');
foreach ($grid as $r) {
    fputcsv($fh, array_map(function ($v) { return $v === null ? '' : $v; }, array_pad($r, 8, '')));
}
fclose($fh);
$p3 = share_bb_extract_rows(share_bb_read_csv_grid($tmp));
check('schedule csv: 4 member rows', $p3['ok'] && count($p3['rows']) === 4);
check('schedule csv: control total', $p3['sheet_total'] === 100510.11);
@unlink($tmp);

// real xlsx, if it is available next to the repo (optional)
$xlsx = 'C:/Users/Admin/tapstemco-share-bb-backup-20261215/member_shares_beginning_balance.xlsx';
if (is_file($xlsx) && class_exists('ZipArchive')) {
    $rx = share_bb_read_excel_grid($xlsx);
    $px = $rx['ok'] ? share_bb_extract_rows($rx['grid']) : array('ok' => false);
    check('xlsx: read first sheet', $rx['ok'] && $rx['sheet'] === 'Schedule Paidup Capital');
    check('xlsx: 424 member rows', $px['ok'] && count($px['rows']) === 424);
    $sum = 0;
    if ($px['ok']) {
        foreach ($px['rows'] as $r) {
            $sum += (float) $r['amount'];
        }
    }
    check('xlsx: total 100510.11', abs(round($sum, 2) - 100510.11) < 0.001);
    check('xlsx: control total 100510.11', $px['ok'] && $px['sheet_total'] === 100510.11);
}

// ---- names --------------------------------------------------------------
check('name exact', share_bb_name_similarity('ABANGAN, DOMINGA', 'ABANGAN', 'DOMINGA') === 1.0);
check('name spelling variant is similar', share_bb_name_similarity('ALCAZAR, ANTONIETTE', 'ALCAZAR', 'ANTONETTE') >= 0.6);
check('name with maiden suffix is similar', share_bb_name_similarity('ABOYME, SHELLA MAE (AUXTERO)', 'ABOYME', 'SHELLA MAE') >= 0.6);
check('different person is dissimilar', share_bb_name_similarity('YLAYA, MA. JANECE', 'YBAÑEZ', 'AIVE', 'CABASAG') < 0.6);
check('blank sheet name -> no review', share_bb_name_similarity('', 'X', 'Y') === 1.0);

// ---- comment ------------------------------------------------------------
$dot = "\xC2\xB7";
$c = sl_comment_build_share_beginning_balance('2024-12-31', 'BB-SH-2024-12-31-001');
check('comment format', $c === "Beginning Balance as of 12/31/2024 $dot Deposit on Shares $dot BB-SH-2024-12-31-001");
check('comment <= 190 chars', strlen($c) <= 190);
check('comment latin1 safe', preg_match('/^[\x20-\x7E\xA0-\xFF]+$/', $c) === 1);
check('comment without batch', sl_comment_build_share_beginning_balance('2024-12-31') === "Beginning Balance as of 12/31/2024 $dot Deposit on Shares");
check('bb detected by system comment', sl_comment_is_beginning_balance('', 'BEGINNING BALANCE') === true);
check('bb detected by comment', sl_comment_is_beginning_balance($c, '') === true);
check('void bb not flagged', sl_comment_is_beginning_balance('VOID-ABC - x', 'VOID BEGINNING BALANCE') === false);
check('normal buy not flagged', sl_comment_is_beginning_balance('Loan Disbursement LN307', 'BUY SHARE') === false);

// ---- cash disbursement share accounts ----------------------------------
$share_accounts = cd_sl_share_accounts();
check('30300 is a share account', in_array('30300', $share_accounts, true));
check('30130 still listed as share account', in_array('30130', $share_accounts, true));
$catalog = cd_sl_catalog(array('21110', '21120'), '30130', $share_accounts, array());
check('30130 still classified as CBU when it is the CBU account', cd_sl_kind('30130', $catalog) === 'cbu');
check('30300 classified as share', cd_sl_kind('30300', $catalog) === 'share');
check('21120 still savings', cd_sl_kind('21120', $catalog) === 'savings');
$catalog2 = cd_sl_catalog(array('21110'), '30131', $share_accounts, array());
check('30130 is share when CBU account is different', cd_sl_kind('30130', $catalog2) === 'share');

echo $failures ? "\n$failures FAILED\n" : "\nALL PASSED\n";
exit($failures ? 1 : 0);
