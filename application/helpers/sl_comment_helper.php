<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Subsidiary-ledger (SL) comment helper.
 *
 * Builds meaningful comments for rows posted into the member SLs
 * (contribution_transaction, savings_transaction, share_transaction) from Loan
 * Release / Cash Disbursement, and enriches already-stored legacy comments
 * ("Loan Disbursement LN1265", "Cash Disbursement CD-14981") on the fly when
 * ledgers are displayed - no database rows are changed.
 *
 * Stored formats (all <= 190 chars; contribution_transaction.comment is VARCHAR(200)):
 *   Loan Release LN1265 (Bonus Loan) . LD-00478 . CD-14981
 *   Cash Disbursement CD-15400 . <description>
 * (the separator is the middle dot U+00B7, which exists in latin1 columns).
 *
 * Reversal / void lookups must use sl_comment_loan_match_sql() so legacy
 * "Loan Disbursement LNxxx" rows and new "Loan Release LNxxx ..." rows both match.
 */

if (!function_exists('sl_comment_sep')) {
    function sl_comment_sep() {
        return " \xC2\xB7 ";
    }
}

if (!function_exists('sl_comment_clean')) {
    /**
     * Single-line, latin1-safe text, optionally capped at $max characters.
     */
    function sl_comment_clean($text, $max = 0) {
        $text = (string) $text;
        $clean = @preg_replace('/[^\x{20}-\x{7E}\x{A0}-\x{FF}]+/u', ' ', $text);
        if ($clean === null) {
            // Not valid UTF-8: fall back to plain ASCII.
            $clean = preg_replace('/[^\x20-\x7E]+/', ' ', $text);
        }
        $clean = trim(preg_replace('/\s+/', ' ', (string) $clean));
        $max = (int) $max;
        if ($max > 0) {
            $len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
            if ($len > $max) {
                $cut = max(1, $max - 3);
                $clean = rtrim(function_exists('mb_substr') ? mb_substr($clean, 0, $cut, 'UTF-8') : substr($clean, 0, $cut)) . '...';
            }
        }
        return $clean;
    }
}

if (!function_exists('sl_comment_is_reserved')) {
    /**
     * Free text that would confuse existing string-based ledger logic
     * (void / beginning-balance / interest / source classification).
     */
    function sl_comment_is_reserved($text) {
        return (bool) preg_match('/void|beginning\s+balance|interest|contribution_migrated|cash\s+receipt|journal/i', (string) $text);
    }
}

if (!function_exists('sl_comment_build_loan_release')) {
    /**
     * "Loan Release LN1265 (Bonus Loan) . LD-00478 . CD-14981"
     */
    function sl_comment_build_loan_release($lid, $product = '', $release_no = '', $cd_no = '') {
        $lid = sl_comment_clean($lid, 40);
        $out = 'Loan Release ' . $lid;
        $product = sl_comment_clean($product, 60);
        if ($product !== '' && !sl_comment_is_reserved($product)) {
            $out .= ' (' . $product . ')';
        }
        foreach (array($release_no, $cd_no) as $ref) {
            $ref = sl_comment_clean($ref, 30);
            if ($ref !== '') {
                $out .= sl_comment_sep() . $ref;
            }
        }
        return sl_comment_clean($out, 190);
    }
}

if (!function_exists('sl_comment_build_cash_disbursement')) {
    /**
     * "Cash Disbursement CD-15400 . <description>"
     */
    function sl_comment_build_cash_disbursement($cd_no, $description = '') {
        $out = 'Cash Disbursement ' . sl_comment_clean($cd_no, 40);
        $description = sl_comment_clean($description, 120);
        if ($description !== '' && !sl_comment_is_reserved($description)
            && stripos($description, $cd_no) === false) {
            $out .= sl_comment_sep() . $description;
        }
        return sl_comment_clean($out, 190);
    }
}

if (!function_exists('sl_comment_like_escape')) {
    function sl_comment_like_escape($text) {
        return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $text);
    }
}

if (!function_exists('sl_comment_loan_match_sql')) {
    /**
     * SQL condition matching every SL comment posted for a loan release, old
     * ("Loan Disbursement LN1") and new ("Loan Release LN1 (...) . LD-.. . CD-..").
     * "LN1 " + % keeps LN1 from matching LN12.
     */
    function sl_comment_loan_match_sql($db, $lid, $column = 'comment') {
        $lid = trim((string) $lid);
        $col = preg_replace('/[^A-Za-z0-9_.]/', '', (string) $column);
        return '(' . $col . ' = ' . $db->escape('Loan Disbursement ' . $lid)
            . ' OR ' . $col . ' = ' . $db->escape('Loan Release ' . $lid)
            . ' OR ' . $col . ' LIKE ' . $db->escape(sl_comment_like_escape('Loan Release ' . $lid . ' ') . '%') . ')';
    }
}

if (!function_exists('sl_comment_void_tag')) {
    /**
     * Marker appended to a reversing row: "VOID-<receipt of the original row>".
     * It is what makes a reversal idempotent (same convention as Savings / Share
     * reversals, which use "VOID-<receipt> - reason").
     */
    function sl_comment_void_tag($receipt) {
        return 'VOID-' . sl_comment_clean($receipt, 40);
    }
}

if (!function_exists('sl_comment_build_void')) {
    /**
     * "Void Loan Release LN1265 (Bonus Loan) . LD-00478 . CD-14981 . VOID-<receipt>"
     * The base text is capped so the trailing VOID-<receipt> tag always survives
     * (total <= 190 chars; contribution_transaction.comment is VARCHAR(200)).
     */
    function sl_comment_build_void($base_comment, $receipt) {
        $tag = sl_comment_sep() . sl_comment_void_tag($receipt);
        $base = sl_comment_clean($base_comment);
        if ($base === '') {
            $base = 'Loan Release';
        }
        if (stripos($base, 'Void ') !== 0) {
            $base = 'Void ' . $base;
        }
        $tag_len = strlen($tag);
        return sl_comment_clean($base, max(20, 190 - $tag_len)) . $tag;
    }
}

if (!function_exists('sl_comment_void_match_sql')) {
    /**
     * SQL condition: a reversing row already exists for this receipt (ends with VOID-<receipt>).
     */
    function sl_comment_void_match_sql($db, $receipt, $column = 'comment') {
        $col = preg_replace('/[^A-Za-z0-9_.]/', '', (string) $column);
        return $col . ' LIKE ' . $db->escape('%' . sl_comment_like_escape(sl_comment_void_tag($receipt)));
    }
}

if (!function_exists('sl_comment_reverse_type')) {
    /**
     * Opposite ledger side for a reversing entry (CR <-> DR); '' when not CR/DR.
     */
    function sl_comment_reverse_type($trans_type) {
        $t = strtoupper(trim((string) $trans_type));
        if ($t === 'CR') {
            return 'DR';
        }
        if ($t === 'DR') {
            return 'CR';
        }
        return '';
    }
}

if (!function_exists('sl_comment_void_loan_release')) {
    /**
     * Comment for the reversal of a loan-release SL row. A new-format stored comment
     * is reused as is; a legacy "Loan Disbursement LNxxx" one is enriched from $details
     * (array with product / release_no / cd_no).
     */
    function sl_comment_void_loan_release($stored_comment, $lid, $details, $receipt) {
        $stored = trim((string) $stored_comment);
        if (preg_match('/^(Loan Release \S+ |Cash Disbursement \S+(?: |$))/i', $stored)) {
            $base = $stored;
        } else {
            $d = is_array($details) ? $details : array();
            $base = sl_comment_build_loan_release(
                $lid,
                isset($d['product']) ? $d['product'] : '',
                isset($d['release_no']) ? $d['release_no'] : '',
                isset($d['cd_no']) ? $d['cd_no'] : ''
            );
        }
        return sl_comment_build_void($base, $receipt);
    }
}

if (!function_exists('sl_comment_cd_match_sql')) {
    /**
     * SQL condition matching every SL comment posted for one Cash Disbursement number:
     *   "Cash Disbursement CD-14981"                       (no description)
     *   "Cash Disbursement CD-14981 . <description>"
     *   "Loan Release LN1265 (..) . LD-00478 . CD-14981"   (CD number is the last ref)
     * The number is always delimited by a space (and the end of text or a following
     * space), so CD-14 never matches CD-149 or ACD-14. Reversal rows start with
     * "Void" and never match.
     */
    function sl_comment_cd_match_sql($db, $cd_no, $column = 'comment') {
        $cd_no = sl_comment_clean($cd_no, 30);
        $col = preg_replace('/[^A-Za-z0-9_.]/', '', (string) $column);
        if ($cd_no === '') {
            return '(1 = 0)';
        }
        $esc = sl_comment_like_escape($cd_no);
        return '(' . $col . ' = ' . $db->escape('Cash Disbursement ' . $cd_no)
            . ' OR ' . $col . ' LIKE ' . $db->escape('Cash Disbursement ' . $esc . ' %')
            . ' OR ' . $col . ' LIKE ' . $db->escape('Loan Release % ' . $esc)
            . ' OR ' . $col . ' LIKE ' . $db->escape('Loan Release % ' . $esc . ' %') . ')';
    }
}

if (!function_exists('sl_comment_loan_legacy_match_sql')) {
    /**
     * Only the legacy "Loan Disbursement LNxxx" comment (it carries no CD number).
     */
    function sl_comment_loan_legacy_match_sql($db, $lid, $column = 'comment') {
        $col = preg_replace('/[^A-Za-z0-9_.]/', '', (string) $column);
        return '(' . $col . ' = ' . $db->escape('Loan Disbursement ' . trim((string) $lid)) . ')';
    }
}

if (!function_exists('sl_comment_loan_details')) {
    /**
     * Product name, release no (LD-..) and cash disbursement no (CD-..) for loans.
     *
     * @param array $lids
     * @param int   $cash_disbursement_id Prefer this CD when known (single-loan posting).
     * @return array LID => array('product' => , 'release_no' => , 'cd_no' => )
     */
    function sl_comment_loan_details($lids, $cash_disbursement_id = 0) {
        static $cache = array();
        $CI =& get_instance();
        $out = array();
        $todo = array();
        foreach ((array) $lids as $lid) {
            $lid = trim((string) $lid);
            if ($lid === '') {
                continue;
            }
            $key = $lid . '|' . (int) $cash_disbursement_id;
            if (isset($cache[$key])) {
                $out[$lid] = $cache[$key];
            } else {
                $todo[$lid] = true;
            }
        }
        if (empty($todo)) {
            return $out;
        }
        try {
            $db = $CI->db;
            $has_cd_col = $db->field_exists('cash_disbursement_id', 'loan_contract_disburse');
            $user = function_exists('current_user') ? current_user() : null;
            foreach (array_chunk(array_keys($todo), 200) as $chunk) {
                $db->select('lc.LID, lp.name AS product_name, d.id AS release_id, d.disburse_no AS release_no'
                    . ($has_cd_col ? ', d.cash_disbursement_id AS cd_id, cd.disburse_no AS cd_no' : ", 0 AS cd_id, '' AS cd_no"), FALSE);
                $db->from('loan_contract lc');
                $db->join('loan_product lp', 'lp.id = lc.product_type', 'left');
                $db->join('loan_contract_disburse d', 'd.LID = lc.LID', 'left');
                if ($has_cd_col) {
                    $db->join('cash_disbursements cd', 'cd.id = d.cash_disbursement_id', 'left');
                }
                $db->where_in('lc.LID', $chunk);
                if ($user && !empty($user->PIN)) {
                    $db->where('lc.PIN', $user->PIN);
                }
                $db->order_by('d.id', 'ASC');
                $rows = $db->get()->result();
                $found = array();
                foreach ($rows as $r) {
                    $lid = (string) $r->LID;
                    $row = array(
                        'product' => (string) $r->product_name,
                        'release_no' => (string) $r->release_no,
                        'cd_no' => (string) $r->cd_no,
                    );
                    // Best match wins (later releases win ties): the CD being posted,
                    // then any release linked to a CD, then any release row.
                    $score = 0;
                    if ((int) $cash_disbursement_id > 0 && (int) $r->cd_id === (int) $cash_disbursement_id) {
                        $score = 3;
                    } elseif ($row['cd_no'] !== '') {
                        $score = 2;
                    } elseif ($row['release_no'] !== '') {
                        $score = 1;
                    }
                    if (!isset($found[$lid]) || $score >= $found[$lid]['score']) {
                        $row['score'] = $score;
                        $found[$lid] = $row;
                    }
                }
                foreach ($chunk as $lid) {
                    $row = isset($found[$lid]) ? $found[$lid] : array('product' => '', 'release_no' => '', 'cd_no' => '');
                    unset($row['score']);
                    $cache[$lid . '|' . (int) $cash_disbursement_id] = $row;
                    $out[$lid] = $row;
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'sl_comment_loan_details failed: ' . $e->getMessage());
        }
        return $out;
    }
}

if (!function_exists('sl_comment_cd_details')) {
    /**
     * Cash disbursement description by CD number.
     *
     * @return array disburse_no => description (falls back to paid_to)
     */
    function sl_comment_cd_details($cd_nos) {
        static $cache = array();
        $CI =& get_instance();
        $out = array();
        $todo = array();
        foreach ((array) $cd_nos as $no) {
            $no = trim((string) $no);
            if ($no === '') {
                continue;
            }
            if (isset($cache[$no])) {
                $out[$no] = $cache[$no];
            } else {
                $todo[$no] = true;
            }
        }
        if (empty($todo)) {
            return $out;
        }
        try {
            $db = $CI->db;
            $user = function_exists('current_user') ? current_user() : null;
            foreach (array_chunk(array_keys($todo), 200) as $chunk) {
                $db->select('disburse_no, description, paid_to');
                $db->from('cash_disbursements');
                $db->where_in('disburse_no', $chunk);
                if ($user && !empty($user->PIN)) {
                    $db->where('PIN', $user->PIN);
                }
                $found = array();
                foreach ($db->get()->result() as $r) {
                    $text = trim((string) $r->description) !== '' ? $r->description : $r->paid_to;
                    $found[(string) $r->disburse_no] = (string) $text;
                }
                foreach ($chunk as $no) {
                    $cache[$no] = isset($found[$no]) ? $found[$no] : '';
                    $out[$no] = $cache[$no];
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'sl_comment_cd_details failed: ' . $e->getMessage());
        }
        return $out;
    }
}

if (!function_exists('sl_comment_legacy_map')) {
    /**
     * Batch-enrich legacy stored comments for a whole ledger (2 queries max, no N+1).
     *
     * @param array  $rows  objects or arrays
     * @param string $field comment column name
     * @return array original comment => enriched comment (only for rows that change)
     */
    function sl_comment_legacy_map($rows, $field = 'comment') {
        $loan_by_comment = array();
        $cd_by_comment = array();
        foreach ((array) $rows as $row) {
            if (is_array($row)) {
                $comment = isset($row[$field]) ? $row[$field] : '';
            } else {
                $comment = isset($row->$field) ? $row->$field : '';
            }
            $comment = trim((string) $comment);
            if ($comment === '' || isset($loan_by_comment[$comment]) || isset($cd_by_comment[$comment])) {
                continue;
            }
            if (preg_match('/^Loan (?:Disbursement|Release) ([A-Za-z0-9_\-]+)$/i', $comment, $m)) {
                $loan_by_comment[$comment] = $m[1];
            } elseif (preg_match('/^Cash Disbursement ([A-Za-z0-9_\-]+)$/i', $comment, $m)) {
                $cd_by_comment[$comment] = $m[1];
            }
        }
        $map = array();
        if (!empty($loan_by_comment)) {
            $details = sl_comment_loan_details(array_unique(array_values($loan_by_comment)));
            foreach ($loan_by_comment as $comment => $lid) {
                if (!isset($details[$lid])) {
                    continue;
                }
                $d = $details[$lid];
                $rich = sl_comment_build_loan_release($lid, $d['product'], $d['release_no'], $d['cd_no']);
                if ($rich !== $comment) {
                    $map[$comment] = $rich;
                }
            }
        }
        if (!empty($cd_by_comment)) {
            $details = sl_comment_cd_details(array_unique(array_values($cd_by_comment)));
            foreach ($cd_by_comment as $comment => $no) {
                $rich = sl_comment_build_cash_disbursement($no, isset($details[$no]) ? $details[$no] : '');
                if ($rich !== $comment) {
                    $map[$comment] = $rich;
                }
            }
        }
        return $map;
    }
}

if (!function_exists('sl_comment_rich')) {
    /**
     * Stored comment, or its enriched version when the map knows it.
     */
    function sl_comment_rich($comment, $map = array()) {
        $comment = trim((string) $comment);
        return isset($map[$comment]) ? $map[$comment] : $comment;
    }
}

if (!function_exists('sl_comment_particulars_html')) {
    /**
     * Particulars cell: meaningful comment first, transaction type muted below.
     * Output is HTML-escaped.
     */
    function sl_comment_particulars_html($system_comment, $comment, $map = array()) {
        $system = trim((string) $system_comment);
        $rich = sl_comment_rich($comment, $map);
        if ($rich === '') {
            return $system !== '' ? htmlspecialchars($system, ENT_QUOTES, 'UTF-8') : '&mdash;';
        }
        $html = '<div class="sl-particulars-main">' . htmlspecialchars($rich, ENT_QUOTES, 'UTF-8') . '</div>';
        if ($system !== '' && strcasecmp($system, $rich) !== 0) {
            $html .= '<div class="sl-particulars-tag text-muted" style="font-size:11px;">'
                . htmlspecialchars($system, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        return $html;
    }
}

if (!function_exists('sl_comment_build_share_beginning_balance')) {
    /**
     * "Beginning Balance as of 12/31/2024 . Deposit on Shares . BB-SH-2024-12-31-001"
     */
    function sl_comment_build_share_beginning_balance($as_of, $batch_no = '', $label = 'Deposit on Shares') {
        $ts = strtotime((string) $as_of);
        $out = 'Beginning Balance as of ' . ($ts ? date('m/d/Y', $ts) : sl_comment_clean($as_of, 20));
        $label = sl_comment_clean($label, 40);
        if ($label !== '') {
            $out .= sl_comment_sep() . $label;
        }
        $batch_no = sl_comment_clean($batch_no, 40);
        if ($batch_no !== '') {
            $out .= sl_comment_sep() . $batch_no;
        }
        return sl_comment_clean($out, 190);
    }
}

if (!function_exists('sl_comment_is_beginning_balance')) {
    /**
     * True for beginning balance rows (share / CBU / savings), ignoring void rows.
     */
    function sl_comment_is_beginning_balance($comment, $system_comment = '') {
        $c = strtoupper((string) $comment);
        $s = strtoupper((string) $system_comment);
        if (strpos($c, 'VOID') !== false || strpos($s, 'VOID') !== false) {
            return false;
        }
        return (strpos($c, 'BEGINNING BALANCE') !== false || strpos($s, 'BEGINNING BALANCE') !== false);
    }
}