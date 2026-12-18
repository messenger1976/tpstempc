<?php
/**
 * Focused tests for fractional Bonus Loan terms (e.g. 0.07 months):
 *  - Only Bonus Loan (product id 14 / name "Bonus Loan") accepts decimal terms.
 *  - Non-Bonus Loan products reject fractional terms (< 1 or decimal >= 1).
 *  - Fractional Bonus Loan (< 1) computes installment = principal, interest = 0.00,
 *    total_loan = principal (interest deducted at release), and builds 1 schedule row.
 *  - Due date defaults to May 15 (same year if on/before May 15, next year if after).
 *  - Whole-number Bonus Loans (e.g. 6 months) preserve existing monthly behavior.
 *  - Loan Edit (prepare_edited_contract) unlocks stale LN323 and saves 0.07 -> 18,000.00,
 *    and stored_contract_amortises passes afterward (clearing the CD warning).
 *  - Cash Disbursement release finalization (loan_model::_finalize_linked_loan_release)
 *    wires product_type/product_name and first_due_date into schedule creation.
 *
 * Run: php tests/bonus_loan_fractional_term_test.php
 */

if (!function_exists('current_user')) {
    function current_user() {
        $u = new stdClass();
        $u->PIN = 'TESTPIN';
        return $u;
    }
}

require_once dirname(__DIR__) . '/application/libraries/loanbase.php';

$lb = new Loanbase();
$failures = 0;

function assert_eq($label, $actual, $expected) {
    global $failures;
    if ($actual === $expected) {
        echo "PASS: $label\n";
    } else {
        $failures++;
        echo "FAIL: $label\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
    }
}

function assert_true($label, $cond) {
    assert_eq($label, (bool) $cond, true);
}

// 1. Product allowance
assert_true('Bonus Loan id 14 allows decimal terms', $lb->allows_decimal_term(14));
assert_true('Bonus Loan by name allows decimal terms', $lb->allows_decimal_term(null, 'Bonus Loan'));
assert_eq('Salary Loan id 10 rejects decimal terms', $lb->allows_decimal_term(10, 'Salary Loan'), false);
assert_eq('Cash Advance id 24 rejects decimal terms', $lb->allows_decimal_term(24, 'Cash Advance'), false);

// 2. LN323 quote_contract with term 0.07 on Bonus Loan
$q = $lb->quote_contract(24, 18000, 0.07, 2, 1, 'LN323', 14, 'Bonus Loan');
assert_true('LN323 quote ok', !empty($q['ok']));
assert_eq('LN323 installment_amount is 18000.00', $q['installment_amount'], 18000.0);
assert_eq('LN323 total_interest_amount is 0.00', $q['total_interest_amount'], 0.0);
assert_eq('LN323 total_loan is 18000.00', $q['total_loan'], 18000.0);
assert_true('LN323 quote overrun ok', !empty($q['overrun']['ok']));

// 3. Due date rule: May 15
assert_eq('LN323 (2025-05-14) due 2025-05-15', $lb->first_due_date('2025-05-14', 1, 0.07, 14, 'Bonus Loan'), '2025-05-15');
assert_eq('LN317 (2025-05-09) due 2025-05-15', $lb->first_due_date('2025-05-09', 1, 0.23, 14, 'Bonus Loan'), '2025-05-15');
assert_eq('On May 15 (2025-05-15) due 2025-05-15', $lb->first_due_date('2025-05-15', 1, 0.03, 14, 'Bonus Loan'), '2025-05-15');
assert_eq('After May 15 LN881 (2025-11-12) due 2026-05-15', $lb->first_due_date('2025-11-12', 1, 0.13, 14, 'Bonus Loan'), '2026-05-15');
assert_eq('Whole-number Bonus Loan (6 mo) keeps +1 month', $lb->first_due_date('2025-05-14', 1, 6, 14, 'Bonus Loan'), '2025-06-14');
assert_eq('Salary Loan (12 mo) keeps +1 month', $lb->first_due_date('2025-05-14', 1, 12, 10, 'Salary Loan'), '2025-06-14');

// 4. Repayment schedule for LN323
$due = $lb->first_due_date('2025-05-14', 1, 0.07, 14, 'Bonus Loan');
$sched = $lb->create_repayment_schedule($q['installment_amount'], 24, 0.07, $due, 18000, 'LN323', 2, 1, 14, 'Bonus Loan');
assert_eq('LN323 schedule has exactly 1 row', count($sched), 1);
assert_eq('LN323 row installment_number = 1', $sched[0]['installment_number'], 1);
assert_eq('LN323 row repaydate = 2025-05-15', $sched[0]['repaydate'], '2025-05-15');
assert_eq('LN323 row principle = 18000.00', $sched[0]['principle'], 18000.0);
assert_eq('LN323 row interest = 0.00', $sched[0]['interest'], 0.0);
assert_eq('LN323 row repayamount = 18000.00', $sched[0]['repayamount'], 18000.0);
assert_eq('LN323 row balance = 0', $sched[0]['balance'], 0);
$ov = $lb->schedule_overrun($sched, 18000);
assert_true('LN323 schedule passes schedule_overrun', !empty($ov['ok']));

// 5. Whole-number Bonus Loan (6 months) keeps existing behavior
$q6 = $lb->quote_contract(24, 18000, 6, 2, 1, 'LN_BONUS6', 14, 'Bonus Loan');
assert_true('Bonus Loan 6-month quote ok', !empty($q6['ok']));
assert_eq('Bonus Loan 6-month installment = 3360.00', $q6['installment_amount'], 3360.0);
assert_eq('Bonus Loan 6-month total_interest = 2160.00', $q6['total_interest_amount'], 2160.0);
assert_eq('Bonus Loan 6-month total_loan = 20160.00', $q6['total_loan'], 20160.0);
$s6 = $lb->create_repayment_schedule($q6['installment_amount'], 24, 6, '2025-06-14', 18000, 'LN_BONUS6', 2, 1, 14, 'Bonus Loan');
assert_eq('Bonus Loan 6-month schedule has 6 rows', count($s6), 6);

// 6. Non-Bonus Loan products reject fractional terms (< 1 and decimal >= 1)
$q_sal_frac = $lb->quote_contract(30.027, 18000, 0.07, 1, 1, 'LN_SAL1', 10, 'Salary Loan');
assert_eq('Salary Loan rejects 0.07', $q_sal_frac['ok'], false);
assert_eq('Salary Loan 0.07 reason is decimal_not_allowed', $q_sal_frac['reason'], 'decimal_not_allowed');

$q_sal_dec = $lb->quote_contract(30.027, 18000, 1.5, 1, 1, 'LN_SAL2', 10, 'Salary Loan');
assert_eq('Salary Loan rejects 1.5', $q_sal_dec['ok'], false);
assert_eq('Salary Loan 1.5 reason is decimal_not_allowed', $q_sal_dec['reason'], 'decimal_not_allowed');

$q_ca_frac = $lb->quote_contract(120, 5000, 0.5, 2, 1, 'LN_CA1', 24, 'Cash Advance');
assert_eq('Cash Advance rejects 0.5', $q_ca_frac['ok'], false);

// 7. Loan Edit flow (prepare_edited_contract) for LN323:
//    Stored LN323 has edit=1, disburse=0, term=0, installment=257502.86 -> does not amortise -> unlocked
$prep = $lb->prepare_edited_contract(
    array(
        'LID' => 'LN323',
        'disburse' => 0,
        'edit' => 1,
        'installment_amount' => 257502.86,
        'rate' => 24,
        'term' => 0,
        'principal' => 18000,
        'interest_method' => 2,
        'interval' => 1,
        'product_type' => 14,
        'product_name' => 'Bonus Loan',
    ),
    0,
    array(
        'rate' => 24,
        'principal' => 18000,
        'term' => 0.07,
        'interest_method' => 2,
        'interval' => 1,
        'product_type' => 14,
        'product_name' => 'Bonus Loan',
    )
);
assert_true('LN323 prepare_edited_contract ok', !empty($prep['ok']));
assert_eq('LN323 prepare_edited_contract installment = 18000.00', $prep['installment_amount'], 18000.0);
assert_eq('LN323 prepare_edited_contract interest = 0.00', $prep['total_interest_amount'], 0.0);
assert_eq('LN323 prepare_edited_contract total_loan = 18000.00', $prep['total_loan'], 18000.0);

// After saving, stored_contract_amortises must return true (clears warning & allows CD posting)
assert_true(
    'Saved LN323 (0.07, 18000.00) amortises',
    $lb->stored_contract_amortises(18000.0, 24, 0.07, 18000, 2, 1, 'LN323', 14, 'Bonus Loan')
);
// Stale installment_amount (257502.86) with term 0.07 still fails amortisation
assert_eq(
    'Stale LN323 (0.07, 257502.86) does NOT amortise',
    $lb->stored_contract_amortises(257502.86, 24, 0.07, 18000, 2, 1, 'LN323', 14, 'Bonus Loan'),
    false
);

// 8. Static wiring checks on Cash Disbursement & Loan Edit code paths
$loan_model = file_get_contents(dirname(__DIR__) . '/application/models/loan_model.php');
assert_true('loan_model::_finalize_linked_loan_release uses loanbase->first_due_date', strpos($loan_model, '$this->loanbase->first_due_date(') !== false);
assert_true('loan_model::_finalize_linked_loan_release passes product_type to create_repayment_schedule', (bool) preg_match('/create_repayment_schedule\\([^;]*\\$loaninfo->product_type,\\s*\\$product_name/s', $loan_model));

$loan_ctrl = file_get_contents(dirname(__DIR__) . '/application/controllers/loan.php');
assert_true('loan.php generate_repayment_schedule no longer casts number_istallment to int < 1', strpos($loan_ctrl, '(int) $loaninfo->number_istallment < 1') === false);

if ($failures > 0) {
    echo "\n$failures failed\n";
    exit(1);
}
echo "\nall passed\n";
exit(0);
