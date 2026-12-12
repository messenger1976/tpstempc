<?php
/**
 * Cash Disbursement delete / edit: reverse the Savings, Share and CBU rows it posted
 * (loan_model::reverse_cash_disbursement_subledgers + the wiring in
 * cash_disbursement_model). No database: methods are extracted from the source and run
 * against fakes.
 *
 *   php tests/cash_disbursement_sl_reversal_test.php
 */
define('BASEPATH', dirname(__DIR__) . '/system/');
function log_message($level, $msg) {
}
function current_user() {
    return (object) array('PIN' => 105);
}
require dirname(__DIR__) . '/application/helpers/sl_comment_helper.php';

$failures = 0;
function check($label, $condition) {
    global $failures;
    if ($condition) { echo "ok  $label\n"; return; }
    $failures++;
    echo "FAIL $label\n";
}

/** Escape like CI: quoted, addslashes. */
class Fake_Db {
    public $release = null;          // linked loan_contract_disburse row
    public $release_count = 1;       // releases of the loan
    public $has_cd_col = true;
    public $wheres = array();
    public function escape($s) { return "'" . addslashes($s) . "'"; }
    public function field_exists($f, $t) { return $this->has_cd_col; }
    public function where($k, $v = null, $esc = null) { $this->wheres[] = $k . '=' . $v; return $this; }
    public function order_by($a, $b = '') { return $this; }
    public function limit($n) { return $this; }
    public function get($t) { return new Fake_Row($this->release); }
    public function count_all_results($t) { return $this->release_count; }
}
class Fake_Row {
    private $r;
    public function __construct($r) { $this->r = $r; }
    public function row() { return $this->r; }
}
class Fake_Loader {
    public function model($m) {}
    public function helper($h) {}
}
class Fake_Cd_Model {
    public $cd;
    public function get_cash_disbursement($id) { return $this->cd; }
}

function extract_method($src, $name) {
    $start = strpos($src, 'function ' . $name . '(');
    if ($start === false) { echo "FAIL method $name not found\n"; exit(1); }
    $open = strpos($src, '{', $start);
    $depth = 0; $end = $open;
    for ($i = $open, $n = strlen($src); $i < $n; $i++) {
        if ($src[$i] === '{') { $depth++; }
        elseif ($src[$i] === '}') { $depth--; if ($depth === 0) { $end = $i; break; } }
    }
    return substr($src, $start, $end - $start + 1);
}

$loan_src = file_get_contents(dirname(__DIR__) . '/application/models/loan_model.php');
$cd_src = file_get_contents(dirname(__DIR__) . '/application/models/cash_disbursement_model.php');
$ctl_src = file_get_contents(dirname(__DIR__) . '/application/controllers/cash_disbursement.php');

eval('class Harness { public $db; public $load; public $cash_disbursement_model; public $calls = array(); public $fail = null;
    function _reverse_disbursement_savings_subledgers($ref, $reason = "", $match = null) { $this->calls[] = array("savings", $ref, $reason, $match); return $this->fail === "savings" ? array("success" => false, "message" => "savings failed") : array("success" => true, "count" => 1); }
    function _reverse_disbursement_share_subledgers($ref, $reason = "", $match = null, $types = array("CR")) { $this->calls[] = array("share", $ref, $reason, $match, $types); return $this->fail === "share" ? array("success" => false, "message" => "share failed") : array("success" => true, "count" => 2); }
    function _reverse_disbursement_cbu_subledgers($lid, $reason = "", $match = null) { $this->calls[] = array("cbu", $lid, $reason, $match); return $this->fail === "cbu" ? array("success" => false, "message" => "cbu failed") : array("success" => true, "count" => 3); }
    ' . extract_method($loan_src, 'reverse_cash_disbursement_subledgers') . ' }');

function harness($cd, $release = null, $release_count = 1) {
    $h = new Harness();
    $h->db = new Fake_Db();
    $h->db->release = $release;
    $h->db->release_count = $release_count;
    $h->load = new Fake_Loader();
    $h->cash_disbursement_model = new Fake_Cd_Model();
    $h->cash_disbursement_model->cd = $cd;
    return $h;
}
function cd($no, $lid = '') {
    return (object) array('id' => 975, 'disburse_no' => $no, 'loan_release_lid' => $lid);
}

/** Does a generated "comment = '..' OR comment LIKE '..'" condition match this comment? */
function sql_matches($sql, $comment) {
    if (!preg_match_all("/comment (=|LIKE) '((?:[^'\\\\]|\\\\.)*)'/", $sql, $m, PREG_SET_ORDER)) {
        return false;
    }
    foreach ($m as $part) {
        $pattern = stripslashes($part[2]);
        if ($part[1] === '=') {
            if ($comment === $pattern) { return true; }
            continue;
        }
        $re = '';
        for ($i = 0, $n = strlen($pattern); $i < $n; $i++) {
            $ch = $pattern[$i];
            if ($ch === '\\' && $i + 1 < $n) { $re .= preg_quote($pattern[++$i], '/'); }
            elseif ($ch === '%') { $re .= '.*'; }
            elseif ($ch === '_') { $re .= '.'; }
            else { $re .= preg_quote($ch, '/'); }
        }
        if (preg_match('/^' . $re . '$/s', $comment)) { return true; }
    }
    return false;
}

$dot = "\xC2\xB7";
$db = new Fake_Db();

// --- CD number matching ----------------------------------------------------
$sql = sl_comment_cd_match_sql($db, 'CD-14981');
check('new loan release comment matches its CD', sql_matches($sql, "Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981"));
check('loan release without LD number matches', sql_matches($sql, "Loan Release LN1265 $dot CD-14981"));
check('standalone CD comment matches', sql_matches($sql, "Cash Disbursement CD-14981 $dot Medical assistance"));
check('standalone CD comment without description matches', sql_matches($sql, 'Cash Disbursement CD-14981'));
check('CD-14981 does not match CD-149813', !sql_matches($sql, "Loan Release LN1 $dot CD-149813") && !sql_matches($sql, "Cash Disbursement CD-149813 $dot x"));
$sql14 = sl_comment_cd_match_sql($db, 'CD-14');
check('CD-14 does not match CD-149', !sql_matches($sql14, "Loan Release LN1 (X) $dot LD-1 $dot CD-149") && !sql_matches($sql14, "Cash Disbursement CD-149 $dot x") && !sql_matches($sql14, 'Cash Disbursement CD-149'));
check('CD-14 matches itself', sql_matches($sql14, "Loan Release LN1 (X) $dot LD-1 $dot CD-14") && sql_matches($sql14, "Cash Disbursement CD-14 $dot x"));
check('CD-14 does not match ACD-14', !sql_matches($sql14, "Loan Release LN1 $dot ACD-14"));
check('reversal rows never match', !sql_matches($sql, "Void Loan Release LN1265 (Bonus Loan) $dot LD-00478 $dot CD-14981 $dot VOID-R1")
    && !sql_matches($sql, "Void Cash Disbursement CD-14981 $dot VOID-R1"));
check('legacy loan comment has no CD number so the CD match ignores it', !sql_matches($sql, 'Loan Disbursement LN1265'));
check('legacy match is exact (LN1265 vs LN12650)', sql_matches(sl_comment_loan_legacy_match_sql($db, 'LN1265'), 'Loan Disbursement LN1265')
    && !sql_matches(sl_comment_loan_legacy_match_sql($db, 'LN1265'), 'Loan Disbursement LN12650'));
check('empty CD number matches nothing', sl_comment_cd_match_sql($db, '') === '(1 = 0)');
check('wildcards in the CD number are escaped', !sql_matches(sl_comment_cd_match_sql($db, 'CD_1%'), "Cash Disbursement CD-1234 $dot x"));
check('standalone CD void comment reuses the stored text', sl_comment_void_loan_release("Cash Disbursement CD-5 $dot Rice", '', array(), 'R1') === "Void Cash Disbursement CD-5 $dot Rice $dot VOID-R1");
check('standalone CD void comment without description', sl_comment_void_loan_release('Cash Disbursement CD-5', '', array(), 'R1') === "Void Cash Disbursement CD-5 $dot VOID-R1");

// --- orchestrator ------------------------------------------------------------
// Loan release CD, release still a draft, legacy comment allowed (single release).
$h = harness(cd('CD-14981', 'LN1265'), (object) array('release_status' => 'draft'), 1);
$r = $h->reverse_cash_disbursement_subledgers(975, 'Cash disbursement deleted');
check('draft loan-release CD reverses', $r['success'] === true && $r['savings'] === 1 && $r['share'] === 2 && $r['cbu'] === 3);
check('order is savings, share, cbu', array_map(function ($c) { return $c[0]; }, $h->calls) === array('savings', 'share', 'cbu'));
check('same match condition for all three', $h->calls[0][3] === $h->calls[1][3] && $h->calls[1][3] === $h->calls[2][3]);
check('match covers CD number and the single legacy release', sql_matches($h->calls[0][3], "Loan Release LN1265 $dot CD-14981") && sql_matches($h->calls[0][3], 'Loan Disbursement LN1265'));
check('share reversal covers buys and refunds', $h->calls[1][4] === array('CR', 'DR'));
check('cbu gets the loan id for enrichment', $h->calls[2][1] === 'LN1265');
check('savings ref is the loan id', $h->calls[0][1] === 'LN1265');

// Two releases for the loan: legacy comment is NOT matched (could belong to the other release).
$h = harness(cd('CD-14981', 'LN1265'), (object) array('release_status' => 'draft'), 2);
$h->reverse_cash_disbursement_subledgers(975);
check('legacy comment skipped when the loan has other releases', !sql_matches($h->calls[0][3], 'Loan Disbursement LN1265') && sql_matches($h->calls[0][3], "Loan Release LN1265 $dot CD-14981"));

// Paid release: refuse, touch nothing.
$h = harness(cd('CD-14981', 'LN1265'), (object) array('release_status' => 'paid'), 1);
$r = $h->reverse_cash_disbursement_subledgers(975);
check('paid release is refused and nothing is reversed', $r['success'] === false && strpos($r['message'], 'already paid') !== false && count($h->calls) === 0);

// Standalone CD (no loan).
$h = harness(cd('CD-15400'));
$r = $h->reverse_cash_disbursement_subledgers(975);
check('standalone CD reverses its Cash Disbursement rows', $r['success'] && count($h->calls) === 3
    && sql_matches($h->calls[0][3], "Cash Disbursement CD-15400 $dot Rice subsidy") && !sql_matches($h->calls[0][3], 'Loan Disbursement LN1265'));
check('standalone CD uses the CD number as reference and no loan id', $h->calls[0][1] === 'CD-15400' && $h->calls[2][1] === '');

// Unknown CD / blank number: nothing to do.
$h = harness(null);
$r = $h->reverse_cash_disbursement_subledgers(1);
check('missing CD is a no-op', $r['success'] && count($h->calls) === 0);
$h = harness(cd('  '));
$r = $h->reverse_cash_disbursement_subledgers(1);
check('blank CD number is a no-op', $r['success'] && count($h->calls) === 0);

// Failures stop the chain and are returned (the caller rolls back).
foreach (array('savings' => 1, 'share' => 2, 'cbu' => 3) as $stage => $calls_made) {
    $h = harness(cd('CD-1'));
    $h->fail = $stage;
    $r = $h->reverse_cash_disbursement_subledgers(975);
    check("$stage failure is returned and stops the chain", $r['success'] === false && $r['message'] === "$stage failed" && count($h->calls) === $calls_made);
}

// --- wiring in delete / edit --------------------------------------------------
$del = extract_method($cd_src, 'delete_cash_disbursement');
$upd = extract_method($cd_src, 'update_cash_disbursement');
check('delete: schema ensure before trans_start', strpos($del, 'ensure_release_workflow_columns') < strpos($del, 'trans_start'));
check('delete: reversal inside the transaction, before the journal/header delete',
    strpos($del, 'trans_start') < strpos($del, 'reverse_cash_disbursement_subledgers')
    && strpos($del, 'reverse_cash_disbursement_subledgers') < strpos($del, '_delete_journal_entries_for_disbursement')
    && strpos($del, 'reverse_cash_disbursement_subledgers') < strpos($del, 'DELETE FROM cash_disbursements'));
check('delete: failure rolls back and returns false', preg_match('/reverse_cash_disbursement_subledgers.*?_trans_status = FALSE;\s*\$this->db->trans_complete\(\);\s*return false;/s', $del) === 1);
check('delete: release status goes back through the existing unlink (draft -> pending)', strpos($del, 'unlink_pending_release_cash_disbursement') > strpos($del, 'reverse_cash_disbursement_subledgers'));
check('edit: reversal before the old journal entry is deleted and before the header changes',
    strpos($upd, 'reverse_cash_disbursement_subledgers') < strpos($upd, '_delete_journal_entries_for_disbursement')
    && strpos($upd, 'reverse_cash_disbursement_subledgers') < strpos($upd, 'UPDATE cash_disbursements SET'));
check('edit: schema ensure before trans_start and failure rolls back', strpos($upd, 'ensure_release_workflow_columns') < strpos($upd, 'trans_start')
    && preg_match('/reverse_cash_disbursement_subledgers.*?_trans_status = FALSE;\s*\$this->db->trans_complete\(\);\s*return false;/s', $upd) === 1);
check('controller shows the failure detail on delete and edit', substr_count($ctl_src, 'cash_disbursement_model->last_error') === 2);

// --- the reversers accept a custom match -------------------------------------
foreach (array('_reverse_disbursement_savings_subledgers', '_reverse_disbursement_share_subledgers', '_reverse_disbursement_cbu_subledgers') as $m) {
    $body = extract_method($loan_src, $m);
    check("$m uses the optional match condition", strpos($body, '$match_sql !== null ? $match_sql : sl_comment_loan_match_sql') !== false);
}

echo $failures === 0 ? "\nAll checks passed.\n" : "\n$failures check(s) failed.\n";
exit($failures === 0 ? 0 : 1);