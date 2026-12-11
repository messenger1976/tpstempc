<?php
/**
 * Subsidiary-ledger comment helper: stored comment formats, reversal matching,
 * safe text. No database.
 *
 *   php tests/sl_comment_helper_test.php
 */
define('BASEPATH', dirname(__DIR__) . '/system/');
function log_message($level, $msg) {
}

class Fake_Db {
    public function escape($s) {
        return "'" . addslashes($s) . "'";
    }
}

require dirname(__DIR__) . '/application/helpers/sl_comment_helper.php';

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

$dot = "\xC2\xB7";

// Loan release comment.
$c = sl_comment_build_loan_release('LN1265', 'Bonus Loan', 'LD-00478', 'CD-14981');
check('loan release full', $c === "Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981");
check('loan release without product', sl_comment_build_loan_release('LN1', '', '', 'CD-1') === "Loan Release LN1 $dot CD-1");
check('loan release only LID', sl_comment_build_loan_release('LN1') === 'Loan Release LN1');
check('product with reserved word is dropped', sl_comment_build_loan_release('LN1', 'Interest Free Loan', '', 'CD-1') === "Loan Release LN1 $dot CD-1");
check('loan release is latin1 safe and <= 190', strlen(sl_comment_build_loan_release('LN1', str_repeat('x', 500), str_repeat('y', 500), str_repeat('z', 500))) <= 190);

// Cash disbursement comment.
check('cd with description', sl_comment_build_cash_disbursement('CD-15400', 'Medical assistance') === "Cash Disbursement CD-15400 $dot Medical assistance");
check('cd without description', sl_comment_build_cash_disbursement('CD-15400', '') === 'Cash Disbursement CD-15400');
check('cd description repeating CD no is dropped', sl_comment_build_cash_disbursement('CD-15400', 'Payment CD-15400') === 'Cash Disbursement CD-15400');
check('cd description with void/beginning balance dropped',
    sl_comment_build_cash_disbursement('CD-1', 'VOID of beginning balance') === 'Cash Disbursement CD-1');
check('cd long description capped at 190', strlen(sl_comment_build_cash_disbursement('CD-1', str_repeat('a b ', 200))) <= 190);

// Stored comments must not trip void / beginning balance / interest / source detection.
foreach (array($c, sl_comment_build_cash_disbursement('CD-1', 'Rice subsidy')) as $stored) {
    check('no reserved words in: ' . $stored, !sl_comment_is_reserved($stored) && strpos(strtoupper($stored), 'VOID') === false);
}

// Text cleaning.
check('control chars and newlines collapsed', sl_comment_clean("a\r\nb\t c") === 'a b c');
check('non latin1 chars removed', sl_comment_clean("Loan \xE2\x82\xAC 1") === 'Loan 1');
check('invalid utf-8 does not return empty', sl_comment_clean("Loan \xFF\xFE ok") !== '');

// Reversal matching: old, new, and no LN12 vs LN1 collision.
$sql = sl_comment_loan_match_sql(new Fake_Db(), 'LN1265');
check('match sql has legacy exact', strpos($sql, "comment = 'Loan Disbursement LN1265'") !== false);
check('match sql has new exact', strpos($sql, "comment = 'Loan Release LN1265'") !== false);
check('match sql has new prefix with trailing space', strpos($sql, "comment LIKE 'Loan Release LN1265 %'") !== false);
$sql_like = sl_comment_loan_match_sql(new Fake_Db(), 'LN_1%');
check('LIKE wildcards in LID are escaped', strpos($sql_like, 'LN\\\\_1\\\\%') !== false);

// Legacy map does nothing (and needs no DB) for ordinary comments.
$rows = array(
    (object) array('comment' => 'BEGINNING BALANCE'),
    (object) array('comment' => ''),
    (object) array('comment' => 'dep'),
    (object) array('comment' => "Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981"),
);
check('legacy map ignores plain and already rich comments', sl_comment_legacy_map($rows) === array());
check('sl_comment_rich passes unknown through', sl_comment_rich(' dep ', array()) === 'dep');
check('sl_comment_rich uses map', sl_comment_rich('Loan Disbursement LN1', array('Loan Disbursement LN1' => 'X')) === 'X');

// Void / reversal comments and idempotency markers.
$void = sl_comment_build_void("Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981", '000ZGMW90001');
check('void comment', $void === "Void Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981 $dot VOID-000ZGMW90001");
check('void comment does not double the Void prefix', strpos(sl_comment_build_void('Void Loan Release LN1', 'R1'), 'Void Void') === false);

check('void comment <= 190 chars', strlen(sl_comment_build_void(str_repeat('x ', 400), 'ABC123456789')) <= 190);
check('void comment ends with the void tag', substr(sl_comment_build_void(str_repeat('x ', 400), 'ABC123456789'), -17) === 'VOID-ABC123456789');
check('void comment starts with Void (ledger shows it as a void)', stripos($void, 'void') === 0);
// A reversal must never match the loan-release lookup again (it starts with "Void ").
check('void comment is not a loan release row', strpos($void, 'Loan Release LN1265 ') !== 0 && strpos($void, 'Loan Disbursement') !== 0);
check('legacy comment enriched on void', sl_comment_void_loan_release('Loan Disbursement LN1265', 'LN1265',
    array('product' => 'Bonus Loan', 'release_no' => 'LD-00478', 'cd_no' => 'CD-14981'), 'R9')
    === "Void Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981 $dot VOID-R9");
check('legacy comment without details', sl_comment_void_loan_release('Loan Disbursement LN7', 'LN7', array(), 'R9') === "Void Loan Release LN7 $dot VOID-R9");
check('new comment reused on void', sl_comment_void_loan_release("Loan Release LN7 (X) $dot CD-1", 'LN7', array(), 'R9') === "Void Loan Release LN7 (X) $dot CD-1 $dot VOID-R9");
check('void tag sql is an exact suffix match', sl_comment_void_match_sql(new Fake_Db(), 'R9') === "comment LIKE '%VOID-R9'");
check('void tag sql escapes wildcards', strpos(sl_comment_void_match_sql(new Fake_Db(), 'R_9%'), 'VOID-R\\\\_9\\\\%') !== false);
check('reverse type CR->DR', sl_comment_reverse_type('CR') === 'DR');
check('reverse type dr->CR', sl_comment_reverse_type(' dr ') === 'CR');
check('reverse type other is empty', sl_comment_reverse_type('INT') === '');

// HTML output is escaped.
$html = sl_comment_particulars_html('DEPOSIT [CASH DISBURSEMENT]', '<script>alert(1)</script>');
check('html escaped', strpos($html, '<script>') === false && strpos($html, '&lt;script&gt;') !== false);
check('html keeps type tag', strpos($html, 'DEPOSIT [CASH DISBURSEMENT]') !== false);
check('empty comment shows type only', sl_comment_particulars_html('INTEREST', '') === 'INTEREST');
check('nothing shows dash', sl_comment_particulars_html('', '') === '&mdash;');

echo $failures === 0 ? "\nAll checks passed.\n" : "\n$failures check(s) failed.\n";
exit($failures === 0 ? 0 : 1);