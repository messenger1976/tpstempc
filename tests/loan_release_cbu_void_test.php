<?php
/**
 * Loan release void: CBU reversal (loan_model::_reverse_disbursement_cbu_subledgers).
 * No real database: the method is extracted from the source and run against fakes,
 * so this checks direction, comment, idempotency, the balance guard and that nothing
 * is filtered by PIN of members_contribution.
 *
 *   php tests/loan_release_cbu_void_test.php
 */
define('BASEPATH', dirname(__DIR__) . '/system/');
function log_message($level, $msg) {
}
function current_user() {
    return (object) array('PIN' => 105);
}
function &get_instance() {
    // No database: sl_comment_loan_details() swallows the error and returns no details.
    static $ci;
    if ($ci === null) {
        $ci = (object) array('db' => null);
    }
    return $ci;
}
require dirname(__DIR__) . '/application/helpers/sl_comment_helper.php';

class Fake_Result {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function result() { return $this->rows; }
}

/** Query-builder fake: remembers wheres; "VOID-<receipt>" checks use $voided. */
class Fake_Db {
    public $rows = array();
    public $voided = array();
    public $wheres = array();
    public $first_lookup = array();
    public function escape($s) { return "'" . addslashes($s) . "'"; }
    public function where($k, $v = null, $esc = null) { $this->wheres[] = is_array($k) ? json_encode($k) : ($esc === null && $v !== null ? $k . '=' . $v : $k); return $this; }
    public function where_in($k, $v) { $this->wheres[] = $k . ' IN ' . json_encode($v); return $this; }
    public function order_by($a, $b = '') { return $this; }
    public function get($table) {
        $rows = $this->rows;
        if (empty($this->first_lookup)) {
            $this->first_lookup = $this->wheres;
        }
        $this->wheres = array();
        return new Fake_Result($rows);
    }
    public function count_all_results($table) {
        $hit = 0;
        foreach ($this->wheres as $w) {
            foreach ($this->voided as $receipt) {
                if (strpos($w, "'%VOID-" . $receipt . "'") !== false) {
                    $hit++;
                }
            }
        }
        $this->wheres = array();
        return $hit;
    }
}

class Fake_Loader {
    public function model($m) {}
    public function helper($h) {}
}

class Fake_Contribution {
    public $balance = 1000;
    public $calls = array();
    public $fail = false;
    public function contribution_balance($pid, $member_id) {
        return (object) array('balance' => $this->balance, 'PIN' => 0); // legacy PIN = 0 row
    }
    public function debit($pid, $member_id, $paymethod, $amount, $comment = '', $cheque_num = '', $date = '', $system_comment = '') {
        $this->calls[] = array('DR', $pid, $member_id, $paymethod, $amount, $comment, $system_comment);
        if ($this->fail) { return false; }
        $this->balance -= $amount;
        return 'RCPT-DR-' . count($this->calls);
    }
    public function credit($pid, $member_id, $paymethod, $amount, $comment, $cheque_num, $month, $auto = 0, $date = '', $system_comment = '') {
        $this->calls[] = array('CR', $pid, $member_id, $paymethod, $amount, $comment, $system_comment);
        if ($this->fail) { return false; }
        $this->balance += $amount;
        return 'RCPT-CR-' . count($this->calls);
    }
}

// Pull the real method out of loan_model.php.
$src = file_get_contents(dirname(__DIR__) . '/application/models/loan_model.php');
$start = strpos($src, 'function _reverse_disbursement_cbu_subledgers(');
if ($start === false) { echo "FAIL method not found\n"; exit(1); }
$open = strpos($src, '{', $start);
$depth = 0; $end = $open;
for ($i = $open, $n = strlen($src); $i < $n; $i++) {
    if ($src[$i] === '{') { $depth++; }
    elseif ($src[$i] === '}') { $depth--; if ($depth === 0) { $end = $i; break; } }
}
$method = substr($src, $start, $end - $start + 1);
eval('class Harness { public $db; public $load; public $contribution_model; ' . $method . ' }');

$failures = 0;
function check($label, $condition) {
    global $failures;
    if ($condition) { echo "ok  $label\n"; return; }
    $failures++;
    echo "FAIL $label\n";
}
function harness($rows, $voided = array(), $balance = 1000) {
    $h = new Harness();
    $h->db = new Fake_Db();
    $h->db->rows = $rows;
    $h->db->voided = $voided;
    $h->load = new Fake_Loader();
    $h->contribution_model = new Fake_Contribution();
    $h->contribution_model->balance = $balance;
    return $h;
}
function row($receipt, $type, $amount, $comment, $pid = 316) {
    return (object) array('receipt' => $receipt, 'trans_type' => $type, 'amount' => $amount, 'comment' => $comment,
        'paymethod' => 'CASH DISBURSEMENT', 'PID' => $pid, 'member_id' => '2004-00145');
}
$dot = "\xC2\xB7";
$new = "Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981";

// 1. CR release row -> one DR reversal with the "Void Loan Release ..." comment.
$h = harness(array(row('R1', 'CR', 500, $new)));
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265', 'x');
$c = $h->contribution_model->calls;
check('reverses one row', $r['success'] === true && $r['count'] === 1 && count($c) === 1);
check('credit is reversed with a debit', $c[0][0] === 'DR' && $c[0][1] === 316 && $c[0][4] == 500);
check('void comment', $c[0][5] === "Void $new $dot VOID-R1");
check('void system comment', $c[0][6] === 'LOAN DISBURSEMENT VOID');
check('original pay method kept', $c[0][3] === 'CASH DISBURSEMENT');
check('balance adjusted by the contribution model (1000 -> 500)', $h->contribution_model->balance == 500);
$lookup = implode(' ', $h->db->first_lookup);
check('lookup is scoped by PIN and matches the loan release comments', strpos($lookup, 'PIN=105') !== false
    && strpos($lookup, "comment = 'Loan Disbursement LN1265'") !== false
    && strpos($lookup, "comment LIKE 'Loan Release LN1265 %'") !== false);

// 2. Legacy comment is enriched.
$h = harness(array(row('R2', 'CR', 100, 'Loan Disbursement LN1265')));
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('legacy row reversed', $r['count'] === 1 && $h->contribution_model->calls[0][5] === "Void Loan Release LN1265 $dot VOID-R2");

// 3. DR release row (offset / refund line) -> CR reversal.
$h = harness(array(row('R3', 'DR', 200, $new)), array(), 0);
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('debit is reversed with a credit, no balance guard', $r['success'] && $h->contribution_model->calls[0][0] === 'CR' && $h->contribution_model->balance == 200);

// 4. Idempotent: already reversed rows are skipped; a second run adds nothing.
$h = harness(array(row('R1', 'CR', 500, $new)), array('R1'));
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('already reversed row is skipped', $r['success'] && $r['count'] === 0 && count($h->contribution_model->calls) === 0);

// 5. Two rows, only one reversed already.
$h = harness(array(row('R4', 'CR', 100, $new), row('R5', 'CR', 50, $new)), array('R4'));
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('only the open row is reversed', $r['count'] === 1 && $h->contribution_model->calls[0][5] === "Void $new $dot VOID-R5");

// 6. A reversal row is never reversed again.
$h = harness(array(row('R6', 'DR', 500, "Void $new $dot VOID-R1")));
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('reversal rows are ignored', $r['success'] && $r['count'] === 0 && count($h->contribution_model->calls) === 0);

// 7. Balance guard: member balance below the credit -> failure, nothing posted.
$h = harness(array(row('R7', 'CR', 500, $new)), array(), 100);
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('insufficient balance blocks the void', $r['success'] === false && strpos($r['message'], 'Cannot reverse CBU') === 0 && count($h->contribution_model->calls) === 0);

// 8. Posting failure is reported (caller rolls the transaction back).
$h = harness(array(row('R8', 'CR', 500, $new)));
$h->contribution_model->fail = true;
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('failed reversal returns an error', $r['success'] === false && strpos($r['message'], 'R8') !== false);

// 9. No CBU rows: nothing to do.
$h = harness(array());
$r = $h->_reverse_disbursement_cbu_subledgers('LN1265');
check('no CBU rows is a no-op success', $r['success'] === true && $r['count'] === 0);

// 10. The lookup uses the shared helper (legacy + new formats, no LN30 / LN307 clash).
$sql = sl_comment_loan_match_sql(new Fake_Db(), 'LN30');
check('LN30 match does not cover LN307', strpos($sql, "LIKE 'Loan Release LN30 %'") !== false && strpos($sql, "LIKE 'Loan Release LN30%'") === false);

// 11. Wired into the void path, after Share and before the GL reversal.
$a = strpos($src, '$share_rev = $this->_reverse_disbursement_share_subledgers(');
$b = strpos($src, '$cbu_rev = $this->_reverse_disbursement_cbu_subledgers(');
$g = strpos($src, "void_gl_lines_with_reversal('loan_contract', \$LID, \$reason, array(");
check('void_loan_disbursement calls the CBU reversal inside the transaction, before GL', $a !== false && $b > $a && $g > $b);

echo $failures === 0 ? "\nAll checks passed.\n" : "\n$failures check(s) failed.\n";
exit($failures === 0 ? 0 : 1);