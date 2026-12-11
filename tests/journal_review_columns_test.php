<?php
/**
 * Journal Entry Review reference number and member name.
 *
 *   php tests/journal_review_columns_test.php
 */
require dirname(__DIR__) . '/application/helpers/journal_review_helper.php';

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

function flags_full() {
    return array(
        'gj_reference_no' => true,
        'gj_document_no' => true,
        'gj_line_id' => true,
        'gj_pin' => true,
        'gj_pid' => true,
        'gj_lid' => true,
        'gj_savings' => true,
        'gj_member_id' => true,
        'members' => true,
        'members_member_id' => true,
        'members_middlename' => true,
        'loan_contract' => true,
        'members_account' => true,
        'cash_disbursements' => true,
        'cd_disburse_no' => true,
        'cd_paid_to' => true,
        'cd_paid_to_type' => true,
        'cd_loan_release_lid' => true,
        'cash_receipts' => true,
        'cr_receipt_no' => true,
        'cr_received_from' => true,
        'cr_received_from_type' => true,
        'cr_loan_repayment_lid' => true,
        'cr_loan_release_lid' => true,
    );
}

echo "Reference numbers\n";
check(
    'cash disbursement uses disbursement no',
    journal_review_resolve_reference('cash_disbursement', array('disburse_no' => 'CD-07245', 'receipt_no' => 'CR-1', 'reference_no' => 'JV-1')) === 'CD-07245'
);
check(
    'cash disbursement trims the number',
    journal_review_resolve_reference('cash_disbursement', array('disburse_no' => '  CD-07245  ')) === 'CD-07245'
);
check(
    'cash disbursement without a number is blank',
    journal_review_resolve_reference('cash_disbursement', array('disburse_no' => '')) === ''
);
check(
    'cash receipt uses receipt no',
    journal_review_resolve_reference('cash_receipt', array('receipt_no' => 'CR-2915', 'disburse_no' => 'CD-1')) === 'CR-2915'
);
check(
    'journal voucher uses reference no',
    journal_review_resolve_reference('general_journal', array('reference_no' => 'JV-2026000001', 'document_no' => 'OR-9')) === 'JV-2026000001'
);
check(
    'journal voucher falls back to document no',
    journal_review_resolve_reference('general_journal', array('reference_no' => '', 'document_no' => ' OR-9 ')) === 'OR-9'
);
check(
    'journal voucher with neither number is blank',
    journal_review_resolve_reference('general_journal', array()) === ''
);

echo "Member names\n";
check(
    'cash disbursement prefers the linked member',
    journal_review_resolve_member('cash_disbursement', array(
        'linked_member_name' => 'Ana  Cruz',
        'paid_to' => 'Office Depot',
        'paid_to_type' => 'supplier',
    )) === 'Ana Cruz'
);
check(
    'cash disbursement member payee',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => 'Juan Dela Cruz',
        'paid_to_type' => 'member',
    )) === 'Juan Dela Cruz'
);
check(
    'cash disbursement loan release payee',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => '  Maria   Santos ',
        'paid_to_type' => 'loan_release',
    )) === 'Maria Santos'
);
check(
    'cash disbursement supplier is not a member',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => 'Office Depot',
        'paid_to_type' => 'supplier',
    )) === ''
);
check(
    'cash disbursement customer is not a member',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => 'Walk-in Buyer',
        'paid_to_type' => 'customer',
    )) === ''
);
check(
    'cash disbursement miscellaneous is not a member',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => 'Petty cash',
        'paid_to_type' => 'miscellaneous',
    )) === ''
);
check(
    'cash disbursement member type with a blank name is blank',
    journal_review_resolve_member('cash_disbursement', array(
        'paid_to' => '   ',
        'paid_to_type' => 'member',
    )) === ''
);
check(
    'cash receipt prefers the linked member',
    journal_review_resolve_member('cash_receipt', array(
        'linked_member_name' => 'Pedro  M  Reyes',
        'received_from' => 'Someone Else',
        'received_from_type' => 'loan_repayment',
    )) === 'Pedro M Reyes'
);
check(
    'cash receipt member payer',
    journal_review_resolve_member('cash_receipt', array(
        'received_from' => 'Pedro Reyes',
        'received_from_type' => 'member',
    )) === 'Pedro Reyes'
);
check(
    'cash receipt loan repayment payer',
    journal_review_resolve_member('cash_receipt', array(
        'received_from' => 'Pedro Reyes',
        'received_from_type' => 'loan_repayment',
    )) === 'Pedro Reyes'
);
check(
    'cash receipt loan restructure payer',
    journal_review_resolve_member('cash_receipt', array(
        'received_from' => 'Liza Gomez',
        'received_from_type' => 'loan_restructure',
    )) === 'Liza Gomez'
);
check(
    'cash receipt supplier is not a member',
    journal_review_resolve_member('cash_receipt', array(
        'received_from' => 'ABC Store',
        'received_from_type' => 'supplier',
    )) === ''
);
check(
    'cash receipt with no party is blank',
    journal_review_resolve_member('cash_receipt', array()) === ''
);
check(
    'journal voucher uses the linked member',
    journal_review_resolve_member('general_journal', array(
        'linked_member_name' => 'Liza Gomez',
    )) === 'Liza Gomez'
);
check(
    'journal voucher without a member is blank',
    journal_review_resolve_member('general_journal', array(
        'paid_to' => 'Juan Dela Cruz',
        'paid_to_type' => 'member',
    )) === ''
);

echo "Display cells\n";
check('blank reference renders an em dash', journal_review_html_text_or_dash('') === '&mdash;');
check('blank member renders an em dash', journal_review_html_text_or_dash('   ') === '&mdash;');
check('reference is escaped', journal_review_html_text_or_dash('CD-1 <x>') === 'CD-1 &lt;x&gt;');
check('member name quotes are escaped', journal_review_html_text_or_dash('Ana "Cruz"') === 'Ana &quot;Cruz&quot;');

$cols = journal_review_column_indexes();
$keys = journal_review_unposted_cell_keys();
check('reference column follows source', $keys[$cols['reference_no']] === 'reference_no' && $cols['reference_no'] === $cols['source'] + 1);
check('member column follows description', $keys[$cols['member_name']] === 'member_name' && $cols['member_name'] === $cols['description'] + 1);
check('date stays sortable after the new reference column', $cols['date'] === 4);
$footer = journal_review_footer_layout();
check(
    'grand total colspan covers every column',
    $footer['label_colspan'] + 2 + $footer['status_colspan'] === $footer['column_count']
        && $footer['column_count'] === count($keys)
        && $footer['label_colspan'] === $cols['debit']
);

echo "Sort and search\n";
check('reference no sorts on reference_no', journal_review_order_sql_column($cols['reference_no']) === 'reference_no');
check('member name sorts on member_name', journal_review_order_sql_column($cols['member_name']) === 'member_name');
check('date still sorts on entrydate', journal_review_order_sql_column($cols['date']) === 'entrydate');
check('debit sorts on total_debit', journal_review_order_sql_column($cols['debit']) === 'total_debit');
check('credit sorts on total_credit', journal_review_order_sql_column($cols['credit']) === 'total_credit');
check('checkbox has no sort column of its own', journal_review_order_sql_column($cols['checkbox']) === 'entrydate');
check('unknown sort index falls back to date', journal_review_order_sql_column(99) === 'entrydate');
check('sort direction accepts asc', journal_review_order_direction('asc') === 'ASC');
check('sort direction rejects anything else', journal_review_order_direction('drop table') === 'DESC');

$search_sql = journal_review_search_filter_sql();
check('search includes reference no', strpos($search_sql, 'reference_no LIKE') !== false);
check('search includes member name', strpos($search_sql, 'member_name LIKE') !== false);
check('search includes the voucher document number', strpos($search_sql, 'alt_reference LIKE') !== false);
check('search placeholder count matches the bound likes', substr_count($search_sql, '?') === 9);

echo "Query shape\n";
$full = flags_full();
$ref_sql = journal_review_sql_crcd_reference($full);
$member_sql = journal_review_sql_crcd_member($full);
check('disbursement number comes from disburse_no', strpos($ref_sql, 'cd.disburse_no') !== false && strpos($ref_sql, 'cash_disbursement') !== false);
check('receipt number comes from receipt_no', strpos($ref_sql, 'cr.receipt_no') !== false && strpos($ref_sql, 'cash_receipt') !== false);
check('cash joins are direct left joins', strpos($member_sql['joins'], 'LEFT JOIN cash_disbursements cd') !== false && strpos($member_sql['joins'], 'LEFT JOIN cash_receipts cr') !== false);
check('loan release links the disbursement to a member', strpos($member_sql['joins'], 'cd_loan.LID = cd.loan_release_lid') !== false && strpos($member_sql['joins'], 'cd_mem.PID = cd_loan.PID') !== false);
check('receipt loan link prefers repayment then release', strpos($member_sql['joins'], 'cr.loan_repayment_lid') !== false && strpos($member_sql['joins'], 'cr.loan_release_lid') !== false);
check('cash receipt and disbursement joins are not derived tables', stripos($member_sql['joins'], 'JOIN (') === false);

foreach (journal_review_member_party_types('cash_disbursement') as $type) {
    check('disbursement SQL allows member type ' . $type, strpos($member_sql['select'], "'" . $type . "'") !== false);
}
foreach (journal_review_member_party_types('cash_receipt') as $type) {
    check('receipt SQL allows member type ' . $type, strpos($member_sql['select'], "'" . $type . "'") !== false);
}
check('supplier is not treated as a member', strpos($member_sql['select'], 'supplier') === false);
check('customer is not treated as a member', strpos($member_sql['select'], 'customer') === false);
check('miscellaneous is not treated as a member', strpos($member_sql['select'], 'miscellaneous') === false);
check(
    'cash joins do not reference an outer alias inside a subquery',
    journal_review_sql_subquery_references_outer_alias($member_sql['joins'], array('gje', 'je', 'cd', 'cr')) === ''
);

$jv_ref = journal_review_sql_jv_reference($full);
$ref_pos = strpos($jv_ref, 'gje.reference_no');
$doc_pos = strpos($jv_ref, 'gje.document_no');
check('JV number prefers reference_no over document_no', $ref_pos !== false && $doc_pos !== false && $ref_pos < $doc_pos);
check('JV without number columns selects a blank', journal_review_sql_jv_reference(array()) === "''");
check('document no stays searchable when the JV number is set', strpos(journal_review_sql_jv_alt_reference($full), 'gje.document_no') !== false);

$jv = journal_review_sql_jv_member($full);
check('JV member pick does not join inside the subquery', stripos($jv['pick_subquery'], 'JOIN') === false);
check('JV member pick does not use the outer voucher alias', strpos($jv['pick_subquery'], 'gje.') === false);
check(
    'JV member joins do not use an outer alias inside a subquery',
    journal_review_sql_subquery_references_outer_alias($jv['joins'], array('gje', 'je', 'cd', 'cr', 'jv_line', 'jv_mem', 'jv_pick')) === ''
);
check('JV member can come from a loan line', strpos($jv['joins'], 'loan_contract jv_loan') !== false);
check('JV member can come from a savings line', strpos($jv['joins'], 'members_account jv_sav') !== false);
check('JV member can come from PID', strpos($jv['joins'], 'members jv_mem') !== false);
check('JV member can come from member id', strpos($jv['joins'], 'jv_mem_id.member_id') !== false);

$jv_off = journal_review_sql_jv_member(array('members' => true, 'gj_pin' => true, 'gj_line_id' => true));
check('JV with no link columns does not invent a member', $jv_off['select'] === "''" && $jv_off['joins'] === '');

$cd_only = array(
    'cash_disbursements' => true,
    'cd_disburse_no' => true,
    'cd_paid_to' => true,
);
$cd_ref = journal_review_sql_crcd_reference($cd_only);
$cd_member = journal_review_sql_crcd_member($cd_only);
check('disbursement-only schema still reads disburse_no', strpos($cd_ref, 'cd.disburse_no') !== false && strpos($cd_ref, 'cr.') === false);
check('disbursement-only schema does not join receipts or loans', strpos($cd_member['joins'], 'cash_receipts') === false && strpos($cd_member['joins'], 'loan_contract') === false);
check('disbursement-only schema does not read paid_to without a party type', strpos($cd_member['select'], 'paid_to') === false);

$no_middle = $full;
$no_middle['members_middlename'] = false;
$no_middle_sql = journal_review_sql_crcd_member($no_middle);
$no_middle_jv = journal_review_sql_jv_member($no_middle);
check('missing middlename column is not selected', strpos($no_middle_sql['select'], 'middlename') === false && strpos($no_middle_jv['select'], 'middlename') === false);

$bad_join = "LEFT JOIN (SELECT m.firstname FROM members m JOIN general_journal gj ON gj.PIN = gje.PIN) x ON x.id = gje.id";
check(
    'outer alias inside a subquery is detected',
    journal_review_sql_subquery_references_outer_alias($bad_join, array('gje', 'je')) === 'gje'
);
$safe_join = "LEFT JOIN (SELECT 1 AS id FROM t WHERE (a = 1 OR (b = 2))) x ON x.id = gje.id LEFT JOIN (SELECT 2 AS id FROM u) y ON y.id = je.id";
check(
    'outer alias on the outer ON clause is allowed',
    journal_review_sql_subquery_references_outer_alias($safe_join, array('gje', 'je')) === ''
);

echo "Page wiring\n";
$root = dirname(__DIR__);
$model = file_get_contents($root . '/application/models/finance_model.php');
$controller = file_get_contents($root . '/application/controllers/finance.php');
$view = file_get_contents($root . '/application/views/finance/journal_entry_review.php');
check('review query uses the reference SQL', strpos($model, 'journal_review_sql_crcd_reference') !== false && strpos($model, 'journal_review_sql_jv_reference') !== false);
check('review query uses the member SQL', strpos($model, 'journal_review_sql_crcd_member') !== false && strpos($model, 'journal_review_sql_jv_member') !== false);
check('review query searches with the shared filter', strpos($model, 'journal_review_search_filter_sql') !== false);
check('review query sorts with the shared column map', strpos($model, 'journal_review_order_sql_column') !== false);
check('controller prints reference and member cells', substr_count($controller, 'journal_review_html_text_or_dash') === 2);
check('controller default sort is the date column index', strpos($controller, "\$review_cols['date']") !== false);
check('view headers include ref no and member name', strpos($view, "lang('journal_review_ref_no')") !== false && strpos($view, "lang('journal_review_member_name')") !== false);
check('view footer colspan comes from the shared layout', strpos($view, 'journal_review_footer_layout') !== false);
check(
    'view sort and amount columns use the shared indexes',
    strpos($view, "\$jer_cols['date']") !== false
        && strpos($view, "\$jer_cols['debit']") !== false
        && strpos($view, "\$jer_cols['credit']") !== false
        && strpos($view, "\$jer_cols['reference_no']") !== false
        && strpos($view, "\$jer_cols['actions']") !== false
        && strpos($view, "\$jer_cols['line_items']") !== false
);
check('view search placeholder is translated', strpos($view, "lang('journal_review_search_placeholder')") !== false);

foreach (array('english', 'swahili', 'english1') as $lang) {
    $lang_file = file_get_contents($root . '/application/language/' . $lang . '/systemlang_lang.php');
    check(
        $lang . ' has the review column labels',
        strpos($lang_file, "journal_review_ref_no") !== false && strpos($lang_file, "journal_review_member_name") !== false
    );
}

if ($failures > 0) {
    echo "\n$failures failed\n";
    exit(1);
}
echo "\nAll journal review column checks passed\n";
exit(0);
