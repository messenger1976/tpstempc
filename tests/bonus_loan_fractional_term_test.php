<?php
/**
 * Focused tests for fractional Bonus Loan terms (e.g. 0.07 months):
 *  - Only Bonus Loan (product id 14 / name "Bonus Loan") accepts decimal terms.
 *  - Non-Bonus Loan products reject fractional terms (< 1 or decimal >= 1).
 *  - EVERY Bonus Loan (decimal or whole-number term) computes installment = principal,
 *    interest = 0.00, total_loan = principal (interest deducted at release), and
 *    builds 1 schedule row.
 *  - Due date defaults to the next bonus date: May 15 if on/before May 15, Nov 15 if
 *    after May 15 and on/before Nov 15, otherwise May 15 of the next year.
 *  - Release interest (entered on the release worksheet) = principal x 2% x term.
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
assert_eq('After May 15 LN881 (2025-11-12) due 2025-11-15', $lb->first_due_date('2025-11-12', 1, 0.13, 14, 'Bonus Loan'), '2025-11-15');
assert_eq('5.87 released 2025-05-20 due 2025-11-15', $lb->first_due_date('2025-05-20', 1, 5.87, 14, 'Bonus Loan'), '2025-11-15');
assert_eq('On Nov 15 (2025-11-15) due 2025-11-15', $lb->first_due_date('2025-11-15', 1, 6, 14, 'Bonus Loan'), '2025-11-15');
assert_eq('After Nov 15 (2025-11-16) due 2026-05-15', $lb->first_due_date('2025-11-16', 1, 6, 14, 'Bonus Loan'), '2026-05-15');
assert_eq('Whole-number Bonus Loan (6 mo, 2025-01-14) due 2025-05-15', $lb->first_due_date('2025-01-14', 1, 6, 14, 'Bonus Loan'), '2025-05-15');
assert_eq('Whole-number Bonus Loan (1 mo, 2026-04-07) due 2026-05-15', $lb->first_due_date('2026-04-07', 1, 1, 14, 'Bonus Loan'), '2026-05-15');
assert_eq('Bonus Loan term 0 is not single-payment', $lb->is_single_payment_bonus(0, 14, 'Bonus Loan'), false);
assert_eq('is_fractional_bonus_term alias matches is_single_payment_bonus', $lb->is_fractional_bonus_term(6, 14, 'Bonus Loan'), true);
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

// 5. Whole-number Bonus Loan (18,000 x 6) is now single-payment, principal only
$q6 = $lb->quote_contract(24, 18000, 6, 2, 1, 'LN_BONUS6', 14, 'Bonus Loan');
assert_true('Bonus Loan 6-month quote ok', !empty($q6['ok']));
assert_eq('Bonus Loan 6-month installment = 18000.00', $q6['installment_amount'], 18000.0);
assert_eq('Bonus Loan 6-month total_interest = 0.00', $q6['total_interest_amount'], 0.0);
assert_eq('Bonus Loan 6-month total_loan = 18000.00', $q6['total_loan'], 18000.0);
$due6 = $lb->first_due_date('2025-01-14', 1, 6, 14, 'Bonus Loan');
$s6 = $lb->create_repayment_schedule($q6['installment_amount'], 24, 6, $due6, 18000, 'LN_BONUS6', 2, 1, 14, 'Bonus Loan');
assert_eq('Bonus Loan 6-month schedule has 1 row', count($s6), 1);
assert_eq('Bonus Loan 6-month row repaydate = 2025-05-15', $s6[0]['repaydate'], '2025-05-15');
assert_eq('Bonus Loan 6-month row principle = 18000.00', $s6[0]['principle'], 18000.0);
assert_eq('Bonus Loan 6-month row interest = 0.00', $s6[0]['interest'], 0.0);
assert_eq('Bonus Loan 6-month row balance = 0', $s6[0]['balance'], 0);
assert_true('Bonus Loan 6-month schedule passes schedule_overrun', !empty($lb->schedule_overrun($s6, 18000)['ok']));

$q1 = $lb->quote_contract(24, 20000, 1, 2, 1, 'LN1265', 14, 'Bonus Loan');
assert_eq('Bonus Loan 1-month (20,000) installment = 20000.00', $q1['installment_amount'], 20000.0);
assert_eq('Bonus Loan 1-month (20,000) total_interest = 0.00', $q1['total_interest_amount'], 0.0);
assert_eq('Bonus Loan 1-month (20,000) total_loan = 20000.00', $q1['total_loan'], 20000.0);

// 5b. Decimal term >= 1: 5.87 released 2025-05-20
$q587 = $lb->quote_contract(24, 18000, 5.87, 2, 1, 'LN_BONUS587', 14, 'Bonus Loan');
assert_true('Bonus Loan 5.87 quote ok', !empty($q587['ok']));
assert_eq('Bonus Loan 5.87 installment = 18000.00', $q587['installment_amount'], 18000.0);
assert_eq('Bonus Loan 5.87 total_interest = 0.00', $q587['total_interest_amount'], 0.0);
assert_eq('Bonus Loan 5.87 total_loan = 18000.00', $q587['total_loan'], 18000.0);
$due587 = $lb->first_due_date('2025-05-20', 1, 5.87, 14, 'Bonus Loan');
$s587 = $lb->create_repayment_schedule($q587['installment_amount'], 24, 5.87, $due587, 18000, 'LN_BONUS587', 2, 1, 14, 'Bonus Loan');
assert_eq('Bonus Loan 5.87 schedule has 1 row', count($s587), 1);
assert_eq('Bonus Loan 5.87 row repaydate = 2025-11-15', $s587[0]['repaydate'], '2025-11-15');
assert_eq('Bonus Loan 5.87 row principle = 18000.00', $s587[0]['principle'], 18000.0);
assert_eq('Bonus Loan 5.87 row interest = 0.00', $s587[0]['interest'], 0.0);
assert_eq('Bonus Loan 5.87 row balance = 0', $s587[0]['balance'], 0);
assert_true('Bonus Loan 5.87 schedule passes schedule_overrun', !empty($lb->schedule_overrun($s587, 18000)['ok']));

// 5c. 0.13 released 2025-11-12 due 2025-11-15 (LN881)
$q013 = $lb->quote_contract(24, 8000, 0.13, 2, 1, 'LN881', 14, 'Bonus Loan');
assert_eq('LN881 0.13 installment = 8000.00', $q013['installment_amount'], 8000.0);
assert_eq('LN881 0.13 total_interest = 0.00', $q013['total_interest_amount'], 0.0);
$due013 = $lb->first_due_date('2025-11-12', 1, 0.13, 14, 'Bonus Loan');
$s013 = $lb->create_repayment_schedule($q013['installment_amount'], 24, 0.13, $due013, 8000, 'LN881', 2, 1, 14, 'Bonus Loan');
assert_eq('LN881 schedule has 1 row', count($s013), 1);
assert_eq('LN881 row repaydate = 2025-11-15', $s013[0]['repaydate'], '2025-11-15');
assert_eq('LN881 row principle = 8000.00', $s013[0]['principle'], 8000.0);

// 5d. Release on 2025-11-16 due 2026-05-15
$due1116 = $lb->first_due_date('2025-11-16', 1, 6, 14, 'Bonus Loan');
$s1116 = $lb->create_repayment_schedule(18000, 24, 6, $due1116, 18000, 'LN_BONUS1116', 2, 1, 14, 'Bonus Loan');
assert_eq('Release 2025-11-16 schedule has 1 row', count($s1116), 1);
assert_eq('Release 2025-11-16 row repaydate = 2026-05-15', $s1116[0]['repaydate'], '2026-05-15');

// 5e. A manual start date typed in schedule generation is respected
$sman = $lb->create_repayment_schedule(18000, 24, 6, '2025-12-01', 18000, 'LN_BONUSMAN', 2, 1, 14, 'Bonus Loan');
assert_eq('Manual start date 2025-12-01 kept', $sman[0]['repaydate'], '2025-12-01');

// 5f. Older whole-number Bonus Loan saved with the monthly installment (3,360):
//     its schedule is still one principal row, but the stored contract does not
//     count as amortising, so Loan Edit stays available while undisbursed.
$sold = $lb->create_repayment_schedule(3360, 24, 6, '2025-05-15', 18000, 'LN_BONUSOLD', 2, 1, 14, 'Bonus Loan');
assert_eq('Old Bonus 6-month stored 3360 -> schedule has 1 row', count($sold), 1);
assert_eq('Old Bonus 6-month stored 3360 -> row principle = 18000.00', $sold[0]['principle'], 18000.0);
assert_eq(
    'Old Bonus 6-month stored 3360 does NOT amortise (Loan Edit offered)',
    $lb->stored_contract_amortises(3360, 24, 6, 18000, 2, 1, 'LN_BONUSOLD', 14, 'Bonus Loan'),
    false
);
assert_true(
    'Bonus 6-month stored 18000 amortises',
    $lb->stored_contract_amortises(18000, 24, 6, 18000, 2, 1, 'LN_BONUS6', 14, 'Bonus Loan')
);
$prep6 = $lb->prepare_edited_contract(
    array('LID' => 'LN_BONUSOLD', 'disburse' => 0, 'edit' => 1, 'installment_amount' => 3360, 'rate' => 24,
        'term' => 6, 'principal' => 18000, 'interest_method' => 2, 'interval' => 1, 'product_type' => 14, 'product_name' => 'Bonus Loan'),
    0,
    array('rate' => 24, 'principal' => 18000, 'term' => 6, 'interest_method' => 2, 'interval' => 1, 'product_type' => 14, 'product_name' => 'Bonus Loan')
);
assert_true('Old Bonus 6-month Loan Edit ok (unlocked)', !empty($prep6['ok']));
assert_eq('Old Bonus 6-month Loan Edit installment = 18000.00', $prep6['installment_amount'], 18000.0);
assert_eq('Old Bonus 6-month Loan Edit interest = 0.00', $prep6['total_interest_amount'], 0.0);

// 5g. Release interest = principal x 2% x term (entered manually on the release worksheet)
assert_eq('Release interest 18,000 x 5.87 = 2,113.20', $lb->bonus_release_interest(18000, 5.87, 24), 2113.20);
assert_eq('Release interest 18,000 x 0.07 = 25.20', $lb->bonus_release_interest(18000, 0.07, 24), 25.20);
assert_eq('Release interest 18,000 x 6 = 2,160.00', $lb->bonus_release_interest(18000, 6, 24), 2160.00);
assert_eq('Release interest 8,000 x 0.13 = 20.80', $lb->bonus_release_interest(8000, 0.13, 24), 20.80);

// 6. Non-Bonus Loan products reject fractional terms (< 1 and decimal >= 1)
$q_sal_frac = $lb->quote_contract(30.027, 18000, 0.07, 1, 1, 'LN_SAL1', 10, 'Salary Loan');
assert_eq('Salary Loan rejects 0.07', $q_sal_frac['ok'], false);
assert_eq('Salary Loan 0.07 reason is decimal_not_allowed', $q_sal_frac['reason'], 'decimal_not_allowed');

$q_sal_dec = $lb->quote_contract(30.027, 18000, 1.5, 1, 1, 'LN_SAL2', 10, 'Salary Loan');
assert_eq('Salary Loan rejects 1.5', $q_sal_dec['ok'], false);
assert_eq('Salary Loan 1.5 reason is decimal_not_allowed', $q_sal_dec['reason'], 'decimal_not_allowed');

$q_ca_frac = $lb->quote_contract(120, 5000, 0.5, 2, 1, 'LN_CA1', 24, 'Cash Advance');
assert_eq('Cash Advance rejects 0.5', $q_ca_frac['ok'], false);

// 6b. Non-Bonus products keep their existing computation
$q_sal6 = $lb->quote_contract(24, 18000, 6, 2, 1, 'LN_SAL6', 10, 'Salary Loan');
assert_true('Salary Loan (flat 24%, 18,000 x 6) quote ok', !empty($q_sal6['ok']));
assert_eq('Salary Loan flat installment = 3360.00 (unchanged)', $q_sal6['installment_amount'], 3360.0);
assert_eq('Salary Loan flat total_interest = 2160.00 (unchanged)', $q_sal6['total_interest_amount'], 2160.0);
assert_eq('Salary Loan flat total_loan = 20160.00 (unchanged)', $q_sal6['total_loan'], 20160.0);
$ssal6 = $lb->create_repayment_schedule($q_sal6['installment_amount'], 24, 6, '2025-06-14', 18000, 'LN_SAL6', 2, 1, 10, 'Salary Loan');
assert_eq('Salary Loan flat schedule has 6 rows (unchanged)', count($ssal6), 6);
assert_eq('Salary Loan flat row interest = 360.00 (unchanged)', $ssal6[0]['interest'], 360.0);
$q_sal12 = $lb->quote_contract(12, 12000, 12, 1, 1, 'LN_SAL12', 10, 'Salary Loan');
assert_true('Salary Loan (reducing 12%, 12,000 x 12) quote ok', !empty($q_sal12['ok']));
assert_eq('Salary Loan reducing installment = 1066.19 (unchanged)', $q_sal12['installment_amount'], 1066.19);
$ssal12 = $lb->create_repayment_schedule($q_sal12['installment_amount'], 12, 12, '2025-06-14', 12000, 'LN_SAL12', 1, 1, 10, 'Salary Loan');
assert_eq('Salary Loan reducing schedule has 12 rows (unchanged)', count($ssal12), 12);
assert_eq('Salary Loan without product args keeps old flat installment', $lb->get_installment(24, 18000, 6, 2, 1), 3360.0);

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
