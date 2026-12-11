<?php
/**
 * Journal Entry Review list: reference number, member name, and DataTables layout.
 *
 * Reference number:
 *   cash disbursement → cash_disbursements.disburse_no
 *   cash receipt      → cash_receipts.receipt_no
 *   journal voucher   → general_journal_entry.reference_no, else document_no
 *
 * Member name is the linked member (loan / savings / CBU / member id), or the
 * payee/payer captured on the voucher when that party is a member. Supplier,
 * customer, and miscellaneous parties are not members.
 *
 * SQL builders below follow journal_review_resolve_reference() and
 * journal_review_resolve_member(). Joins stay on the outer query. The only
 * subquery (one journal line per voucher) does not reference an outer alias
 * in JOIN ON — older MariaDB rejects that.
 */

if (!function_exists('journal_review_unposted_cell_keys')) {
    /**
     * DataTables cell order for the unposted review table.
     *
     * @return array
     */
    function journal_review_unposted_cell_keys() {
        return array(
            'checkbox',
            'entry_id',
            'source',
            'reference_no',
            'date',
            'description',
            'member_name',
            'created_by',
            'line_items',
            'debit',
            'credit',
            'status',
            'actions',
        );
    }
}

if (!function_exists('journal_review_column_indexes')) {
    /**
     * @return array map of cell key => DataTables column index
     */
    function journal_review_column_indexes() {
        $out = array();
        foreach (journal_review_unposted_cell_keys() as $index => $key) {
            $out[$key] = (int) $index;
        }
        return $out;
    }
}

if (!function_exists('journal_review_footer_layout')) {
    /**
     * Grand-total footer: label colspan, then debit, credit, then status colspan.
     *
     * @return array
     */
    function journal_review_footer_layout() {
        $cols = journal_review_column_indexes();
        $column_count = count(journal_review_unposted_cell_keys());
        $label_colspan = (int) $cols['debit'];
        $status_colspan = (int) $cols['actions'] - (int) $cols['credit'];
        return array(
            'label_colspan' => $label_colspan,
            'status_colspan' => $status_colspan,
            'column_count' => $column_count,
        );
    }
}

if (!function_exists('journal_review_order_sql_column')) {
    /**
     * Whitelisted ORDER BY column for a DataTables column index.
     *
     * @param int $index
     * @return string
     */
    function journal_review_order_sql_column($index) {
        $cols = journal_review_column_indexes();
        $map = array(
            $cols['entry_id'] => 'entryid',
            $cols['source'] => 'entry_source',
            $cols['reference_no'] => 'reference_no',
            $cols['date'] => 'entrydate',
            $cols['description'] => 'description',
            $cols['member_name'] => 'member_name',
            $cols['created_by'] => 'createdby',
            $cols['line_items'] => 'line_count',
            $cols['debit'] => 'total_debit',
            $cols['credit'] => 'total_credit',
            $cols['status'] => 'total_debit',
        );
        $index = (int) $index;
        if (!isset($map[$index])) {
            return 'entrydate';
        }
        return $map[$index];
    }
}

if (!function_exists('journal_review_order_direction')) {
    /**
     * @param string $dir
     * @return string ASC|DESC
     */
    function journal_review_order_direction($dir) {
        return strtoupper(trim((string) $dir)) === 'ASC' ? 'ASC' : 'DESC';
    }
}

if (!function_exists('journal_review_search_filter_sql')) {
    /**
     * Outer-query search predicate. Placeholders are all the same LIKE value.
     * reference_no / member_name / alt_reference (JV document no) are included.
     *
     * @return string
     */
    function journal_review_search_filter_sql() {
        return " AND (
            CAST(entryid AS CHAR) LIKE ?
            OR description LIKE ?
            OR entry_source LIKE ?
            OR reference_no LIKE ?
            OR member_name LIKE ?
            OR alt_reference LIKE ?
            OR DATE_FORMAT(entrydate, '%b %d, %Y') LIKE ?
            OR DATE_FORMAT(entrydate, '%Y-%m-%d') LIKE ?
            OR createdby IN (SELECT id FROM users WHERE username LIKE ?)
        )";
    }
}

if (!function_exists('journal_review_collapse_name')) {
    /**
     * @param string $name
     * @return string
     */
    function journal_review_collapse_name($name) {
        $name = trim(preg_replace('/\s+/', ' ', (string) $name));
        return $name;
    }
}

if (!function_exists('journal_review_member_party_types')) {
    /**
     * Payee/payer types that store a member name on the voucher header.
     *
     * @param string $entry_source
     * @return array
     */
    function journal_review_member_party_types($entry_source) {
        $source = strtolower(trim((string) $entry_source));
        if ($source === 'cash_disbursement') {
            return array('member', 'loan_release');
        }
        if ($source === 'cash_receipt') {
            return array('member', 'loan_repayment', 'loan_restructure');
        }
        return array();
    }
}

if (!function_exists('journal_review_resolve_reference')) {
    /**
     * Document / voucher number for one review row.
     *
     * @param string $entry_source general_journal|cash_receipt|cash_disbursement
     * @param array  $fields disburse_no, receipt_no, reference_no, document_no
     * @return string empty when the source has no number
     */
    function journal_review_resolve_reference($entry_source, $fields) {
        if (!is_array($fields)) {
            $fields = array();
        }
        $source = strtolower(trim((string) $entry_source));
        if ($source === 'cash_disbursement') {
            return trim((string) (isset($fields['disburse_no']) ? $fields['disburse_no'] : ''));
        }
        if ($source === 'cash_receipt') {
            return trim((string) (isset($fields['receipt_no']) ? $fields['receipt_no'] : ''));
        }
        $ref = trim((string) (isset($fields['reference_no']) ? $fields['reference_no'] : ''));
        if ($ref !== '') {
            return $ref;
        }
        return trim((string) (isset($fields['document_no']) ? $fields['document_no'] : ''));
    }
}

if (!function_exists('journal_review_resolve_member')) {
    /**
     * Member display name. Empty when no member is linked.
     *
     * linked_member_name wins (members table via loan, savings, or PID).
     * Otherwise the voucher payee/payer is used only for member party types.
     *
     * @param string $entry_source
     * @param array  $fields linked_member_name, paid_to, paid_to_type, received_from, received_from_type
     * @return string
     */
    function journal_review_resolve_member($entry_source, $fields) {
        if (!is_array($fields)) {
            $fields = array();
        }
        $linked = journal_review_collapse_name(isset($fields['linked_member_name']) ? $fields['linked_member_name'] : '');
        if ($linked !== '') {
            return $linked;
        }
        $source = strtolower(trim((string) $entry_source));
        $types = journal_review_member_party_types($source);
        if ($source === 'cash_disbursement') {
            $type = strtolower(trim((string) (isset($fields['paid_to_type']) ? $fields['paid_to_type'] : '')));
            if (in_array($type, $types, true)) {
                return journal_review_collapse_name(isset($fields['paid_to']) ? $fields['paid_to'] : '');
            }
            return '';
        }
        if ($source === 'cash_receipt') {
            $type = strtolower(trim((string) (isset($fields['received_from_type']) ? $fields['received_from_type'] : '')));
            if (in_array($type, $types, true)) {
                return journal_review_collapse_name(isset($fields['received_from']) ? $fields['received_from'] : '');
            }
            return '';
        }
        return '';
    }
}

if (!function_exists('journal_review_html_text_or_dash')) {
    /**
     * Escape a cell value, or an em dash when it is blank.
     *
     * @param string $value
     * @return string
     */
    function journal_review_html_text_or_dash($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return '&mdash;';
        }
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('journal_review_sql_person_name')) {
    /**
     * Display name from a members alias. Blank when the join misses.
     *
     * @param string $alias
     * @param bool   $include_middle
     * @return string
     */
    function journal_review_sql_person_name($alias, $include_middle = true) {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias);
        if ($alias === '') {
            return "''";
        }
        $middle = $include_middle ? "IFNULL({$alias}.middlename, '')" : "''";
        return "TRIM(REPLACE(REPLACE(CONCAT(IFNULL({$alias}.firstname, ''), ' ', {$middle}, ' ', IFNULL({$alias}.lastname, '')), '  ', ' '), '  ', ' '))";
    }
}

if (!function_exists('journal_review_sql_party_fallback')) {
    /**
     * Payee/payer text used only when the party type is a member type.
     *
     * @param string $type_column
     * @param string $name_column
     * @param array  $types
     * @return string
     */
    function journal_review_sql_party_fallback($type_column, $name_column, $types) {
        $quoted = array();
        if (is_array($types)) {
            foreach ($types as $type) {
                $type = strtolower(trim((string) $type));
                if (!preg_match('/^[a-z_]+$/', $type)) {
                    continue;
                }
                $quoted[] = "'" . $type . "'";
            }
        }
        if (empty($quoted) || $type_column === '' || $name_column === '') {
            return 'NULL';
        }
        return 'CASE WHEN LOWER(' . $type_column . ') IN (' . implode(', ', $quoted) . ") THEN NULLIF(TRIM(" . $name_column . "), '') ELSE NULL END";
    }
}

if (!function_exists('journal_review_sql_jv_reference')) {
    /**
     * JE number: auto reference_no (JV-YYYY######), else manual document_no.
     *
     * @param array $flags
     * @return string
     */
    function journal_review_sql_jv_reference($flags) {
        if (!is_array($flags)) {
            $flags = array();
        }
        $parts = array();
        if (!empty($flags['gj_reference_no'])) {
            $parts[] = "NULLIF(TRIM(gje.reference_no), '')";
        }
        if (!empty($flags['gj_document_no'])) {
            $parts[] = "NULLIF(TRIM(gje.document_no), '')";
        }
        if (empty($parts)) {
            return "''";
        }
        return 'COALESCE(' . implode(', ', $parts) . ", '')";
    }
}

if (!function_exists('journal_review_sql_jv_alt_reference')) {
    /**
     * Manual document number, searched even when the JV reference is also set.
     *
     * @param array $flags
     * @return string
     */
    function journal_review_sql_jv_alt_reference($flags) {
        if (!is_array($flags) || empty($flags['gj_document_no'])) {
            return "''";
        }
        return "COALESCE(NULLIF(TRIM(gje.document_no), ''), '')";
    }
}

if (!function_exists('journal_review_cr_loan_lid_expr')) {
    /**
     * Loan id on a cash receipt: repayment lid, else restructure/release lid.
     *
     * @param array $flags
     * @return string empty when neither column exists
     */
    function journal_review_cr_loan_lid_expr($flags) {
        if (!is_array($flags)) {
            $flags = array();
        }
        $parts = array();
        if (!empty($flags['cr_loan_repayment_lid'])) {
            $parts[] = "NULLIF(TRIM(cr.loan_repayment_lid), '')";
        }
        if (!empty($flags['cr_loan_release_lid'])) {
            $parts[] = "NULLIF(TRIM(cr.loan_release_lid), '')";
        }
        if (empty($parts)) {
            return '';
        }
        if (count($parts) === 1) {
            return $parts[0];
        }
        return 'COALESCE(' . implode(', ', $parts) . ')';
    }
}

if (!function_exists('journal_review_sql_crcd_reference')) {
    /**
     * @param array $flags
     * @return string
     */
    function journal_review_sql_crcd_reference($flags) {
        if (!is_array($flags)) {
            $flags = array();
        }
        $cd = (!empty($flags['cash_disbursements']) && !empty($flags['cd_disburse_no']))
            ? "NULLIF(TRIM(cd.disburse_no), '')"
            : 'NULL';
        $cr = (!empty($flags['cash_receipts']) && !empty($flags['cr_receipt_no']))
            ? "NULLIF(TRIM(cr.receipt_no), '')"
            : 'NULL';
        return "CASE je.reference_type WHEN 'cash_disbursement' THEN COALESCE({$cd}, '') WHEN 'cash_receipt' THEN COALESCE({$cr}, '') ELSE '' END";
    }
}

if (!function_exists('journal_review_sql_crcd_member')) {
    /**
     * Header joins plus member-name expression for cash receipt / disbursement rows.
     * Direct LEFT JOINs only (one voucher → one loan → one member). No subquery,
     * so an outer alias is never used inside JOIN ON of a derived table.
     *
     * @param array $flags
     * @return array select, joins
     */
    function journal_review_sql_crcd_member($flags) {
        if (!is_array($flags)) {
            $flags = array();
        }
        $has_cd = !empty($flags['cash_disbursements']);
        $has_cr = !empty($flags['cash_receipts']);
        if (!$has_cd && !$has_cr) {
            return array('select' => "''", 'joins' => '');
        }

        $joins = '';
        if ($has_cd) {
            $joins .= "\nLEFT JOIN cash_disbursements cd ON je.reference_type = 'cash_disbursement' AND cd.id = je.reference_id AND cd.PIN = je.PIN";
        }
        if ($has_cr) {
            $joins .= "\nLEFT JOIN cash_receipts cr ON je.reference_type = 'cash_receipt' AND cr.id = je.reference_id AND cr.PIN = je.PIN";
        }

        $include_middle = !empty($flags['members_middlename']);
        $can_loan = !empty($flags['loan_contract']) && !empty($flags['members']);
        $cd_linked = "''";
        $cr_linked = "''";

        if ($can_loan && $has_cd && !empty($flags['cd_loan_release_lid'])) {
            $joins .= "\nLEFT JOIN loan_contract cd_loan ON cd.loan_release_lid IS NOT NULL AND TRIM(cd.loan_release_lid) <> '' AND cd_loan.LID = cd.loan_release_lid AND cd_loan.PIN = cd.PIN";
            $joins .= "\nLEFT JOIN members cd_mem ON cd_mem.PID = cd_loan.PID AND cd_mem.PIN = cd_loan.PIN";
            $cd_linked = journal_review_sql_person_name('cd_mem', $include_middle);
        }
        if ($can_loan && $has_cr) {
            $lid_expr = journal_review_cr_loan_lid_expr($flags);
            if ($lid_expr !== '') {
                $joins .= "\nLEFT JOIN loan_contract cr_loan ON cr_loan.PIN = cr.PIN AND cr_loan.LID = {$lid_expr}";
                $joins .= "\nLEFT JOIN members cr_mem ON cr_mem.PID = cr_loan.PID AND cr_mem.PIN = cr_loan.PIN";
                $cr_linked = journal_review_sql_person_name('cr_mem', $include_middle);
            }
        }

        $cd_fallback = 'NULL';
        if ($has_cd && !empty($flags['cd_paid_to']) && !empty($flags['cd_paid_to_type'])) {
            $cd_fallback = journal_review_sql_party_fallback(
                'cd.paid_to_type',
                'cd.paid_to',
                journal_review_member_party_types('cash_disbursement')
            );
        }
        $cr_fallback = 'NULL';
        if ($has_cr && !empty($flags['cr_received_from']) && !empty($flags['cr_received_from_type'])) {
            $cr_fallback = journal_review_sql_party_fallback(
                'cr.received_from_type',
                'cr.received_from',
                journal_review_member_party_types('cash_receipt')
            );
        }

        $cd_expr = $has_cd ? "COALESCE(NULLIF({$cd_linked}, ''), {$cd_fallback}, '')" : "''";
        $cr_expr = $has_cr ? "COALESCE(NULLIF({$cr_linked}, ''), {$cr_fallback}, '')" : "''";
        $select = "CASE je.reference_type WHEN 'cash_disbursement' THEN ({$cd_expr}) WHEN 'cash_receipt' THEN ({$cr_expr}) ELSE '' END";
        return array('select' => $select, 'joins' => $joins);
    }
}

if (!function_exists('journal_review_sql_jv_member')) {
    /**
     * One member name per journal voucher.
     *
     * The pick subquery aggregates general_journal only (no join to an outer
     * alias). Members are joined outside that subquery on the chosen line.
     *
     * @param array $flags
     * @return array select, joins, pick_subquery
     */
    function journal_review_sql_jv_member($flags) {
        if (!is_array($flags)) {
            $flags = array();
        }
        $empty = array('select' => "''", 'joins' => '', 'pick_subquery' => '');
        if (empty($flags['members']) || empty($flags['gj_line_id'])) {
            return $empty;
        }

        $link_preds = array();
        if (!empty($flags['gj_pid'])) {
            $link_preds[] = '(gj.PID IS NOT NULL AND gj.PID <> 0)';
        }
        if (!empty($flags['gj_lid'])) {
            $link_preds[] = "(gj.LID IS NOT NULL AND TRIM(gj.LID) <> '')";
        }
        if (!empty($flags['gj_savings'])) {
            $link_preds[] = "(gj.savings_account IS NOT NULL AND TRIM(gj.savings_account) <> '')";
        }
        if (!empty($flags['gj_member_id']) && !empty($flags['members_member_id'])) {
            $link_preds[] = "(gj.member_id IS NOT NULL AND TRIM(gj.member_id) <> '')";
        }
        if (empty($link_preds)) {
            return $empty;
        }

        $pin_select = !empty($flags['gj_pin']) ? ', gj.PIN AS PIN' : '';
        $pin_group = !empty($flags['gj_pin']) ? ', gj.PIN' : '';
        $pick = "SELECT gj.entryid AS entryid, MIN(gj.id) AS line_id{$pin_select}
            FROM general_journal gj
            WHERE (" . implode(' OR ', $link_preds) . ")
            GROUP BY gj.entryid{$pin_group}";

        $on = 'jv_pick.entryid = gje.id';
        if (!empty($flags['gj_pin'])) {
            $on .= ' AND jv_pick.PIN = gje.PIN';
        }
        $joins = "\nLEFT JOIN (" . $pick . ") jv_pick ON {$on}";
        $joins .= "\nLEFT JOIN general_journal jv_line ON jv_line.id = jv_pick.line_id";

        $include_middle = !empty($flags['members_middlename']);
        $pid_sources = array();
        if (!empty($flags['gj_pid'])) {
            $pid_sources[] = 'NULLIF(jv_line.PID, 0)';
        }
        if (!empty($flags['gj_lid']) && !empty($flags['loan_contract'])) {
            $joins .= "\nLEFT JOIN loan_contract jv_loan ON jv_line.LID IS NOT NULL AND TRIM(jv_line.LID) <> '' AND jv_loan.LID = jv_line.LID AND jv_loan.PIN = gje.PIN";
            $pid_sources[] = 'jv_loan.PID';
        }
        if (!empty($flags['gj_savings']) && !empty($flags['members_account'])) {
            $joins .= "\nLEFT JOIN members_account jv_sav ON jv_line.savings_account IS NOT NULL AND TRIM(jv_line.savings_account) <> '' AND jv_sav.account = jv_line.savings_account AND jv_sav.PIN = gje.PIN";
            $pid_sources[] = 'jv_sav.RFID';
        }

        $name_exprs = array();
        if (!empty($pid_sources)) {
            $joins .= "\nLEFT JOIN members jv_mem ON jv_mem.PIN = gje.PIN AND jv_mem.PID = COALESCE(" . implode(', ', $pid_sources) . ")";
            $name_exprs[] = 'NULLIF(' . journal_review_sql_person_name('jv_mem', $include_middle) . ", '')";
        }
        if (!empty($flags['gj_member_id']) && !empty($flags['members_member_id'])) {
            $pid_guard = !empty($flags['gj_pid']) ? '(jv_line.PID IS NULL OR jv_line.PID = 0) AND ' : '';
            $joins .= "\nLEFT JOIN members jv_mem_id ON {$pid_guard}jv_line.member_id IS NOT NULL AND TRIM(jv_line.member_id) <> '' AND jv_mem_id.member_id = jv_line.member_id AND jv_mem_id.PIN = gje.PIN";
            $name_exprs[] = 'NULLIF(' . journal_review_sql_person_name('jv_mem_id', $include_middle) . ", '')";
        }
        if (empty($name_exprs)) {
            return $empty;
        }
        $select = 'COALESCE(' . implode(', ', $name_exprs) . ", '')";
        return array('select' => $select, 'joins' => $joins, 'pick_subquery' => $pick);
    }
}

if (!function_exists('journal_review_sql_subquery_bodies')) {
    /**
     * Bodies of "JOIN ( ... )" derived tables, respecting nested parentheses.
     *
     * @param string $sql
     * @return array
     */
    function journal_review_sql_subquery_bodies($sql) {
        $bodies = array();
        $sql = (string) $sql;
        $offset = 0;
        $length = strlen($sql);
        while (($pos = stripos($sql, 'JOIN (', $offset)) !== false) {
            $start = strpos($sql, '(', $pos);
            if ($start === false) {
                break;
            }
            $depth = 0;
            $end = null;
            for ($i = $start; $i < $length; $i++) {
                $ch = $sql[$i];
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $i;
                        break;
                    }
                }
            }
            if ($end === null) {
                break;
            }
            $bodies[] = substr($sql, $start + 1, $end - $start - 1);
            $offset = $end + 1;
        }
        return $bodies;
    }
}

if (!function_exists('journal_review_sql_subquery_references_outer_alias')) {
    /**
     * Return the first outer alias referenced inside a derived-table body, or ''.
     * A match means JOIN ON (or any clause) inside the subquery uses the outer query.
     *
     * @param string $sql
     * @param array  $aliases
     * @return string
     */
    function journal_review_sql_subquery_references_outer_alias($sql, $aliases) {
        if (!is_array($aliases)) {
            return '';
        }
        foreach (journal_review_sql_subquery_bodies($sql) as $body) {
            foreach ($aliases as $alias) {
                $alias = (string) $alias;
                if ($alias === '') {
                    continue;
                }
                $pattern = '/(?<![A-Za-z0-9_])' . preg_quote($alias, '/') . '\./';
                if (preg_match($pattern, $body)) {
                    return $alias;
                }
            }
        }
        return '';
    }
}
