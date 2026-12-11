<?php
/**
 * Loan contract installment, interest and total.
 *
 * No database. The figures must match loanbase::create_repayment_schedule()
 * and pass loanbase::schedule_overrun(), which is the guard Cash Disbursement
 * uses before it will post a linked loan release.
 *
 *   php tests/loan_contract_amounts_test.php
 */
function current_user() {
    $user = new stdClass();
    $user->PIN = 'TEST';
    return $user;
}

require dirname(__DIR__) . '/application/libraries/loanbase.php';

$failures = 0;
$lb = new Loanbase();

function check($label, $condition) {
    global $failures;
    if ($condition) {
        echo "ok  $label\n";
        return;
    }
    $failures++;
    echo "FAIL $label\n";
}

function money_is($label, $actual, $expected) {
    check(
        $label . ' (got ' . number_format((float) $actual, 2) . ', expected ' . number_format((float) $expected, 2) . ')',
        abs((float) $actual - (float) $expected) < 0.001
    );
}

function flat_installment($rate, $principal, $term, $interval) {
    $periodic = ($interval === 1) ? (($rate / 12) / 100) : (($rate / 52) / 100);
    return round(($principal / $term) + ($periodic * $principal), 2);
}

function flat_interest($rate, $principal, $term, $interval) {
    $periodic = ($interval === 1) ? (($rate / 12) / 100) : (($rate / 52) / 100);
    return round($periodic * $principal * $term, 2);
}

function declining_installment($rate, $principal, $term, $interval) {
    $periodic = ($interval === 1) ? (($rate / 12) / 100) : (($rate / 52) / 100);
    $up = pow(1 + $periodic, $term);
    $down = $up - 1;
    return round((($principal * ($up / $down)) * $periodic), 2);
}

function assert_quote($label, $rate, $principal, $term, $method, $interval, $expected_installment, $expected_interest) {
    global $lb;
    $quote = $lb->quote_contract($rate, $principal, $term, $method, $interval, 'T1');
    check($label . ' is accepted', !empty($quote['ok']));
    money_is($label . ' installment', $quote['installment_amount'], $expected_installment);
    money_is($label . ' interest', $quote['total_interest_amount'], $expected_interest);
    money_is($label . ' total', $quote['total_loan'], round($principal + $expected_interest, 2));
    check($label . ' schedule amortises', !empty($quote['overrun']['ok']));
    check(
        $label . ' stored installment would post',
        $lb->stored_contract_amortises($quote['installment_amount'], $rate, $term, $principal, $method, $interval, 'T1')
    );
}

// Bonus Loan, the LN219 terms: flat interest, monthly, 20,000 / 2 months / 24%.
assert_quote('flat monthly 20000/2/24', 24, 20000, 2, 2, 1, 10400.00, 800.00);
assert_quote('flat monthly 10000/2/24', 24, 10000, 2, 2, 1, 5200.00, 400.00);
assert_quote('flat monthly 20000/6/24', 24, 20000, 6, 2, 1, 3733.33, 2400.00);
assert_quote('flat monthly 20000/2/12', 12, 20000, 2, 2, 1, 10200.00, 400.00);
assert_quote(
    'flat weekly 20000/4/24',
    24, 20000, 4, 2, 2,
    flat_installment(24, 20000, 4, 2),
    flat_interest(24, 20000, 4, 2)
);
assert_quote(
    'declining monthly 20000/2/24',
    24, 20000, 2, 1, 1,
    declining_installment(24, 20000, 2, 1),
    601.98
);
assert_quote(
    'declining monthly 20000/12/24',
    24, 20000, 12, 1, 1,
    declining_installment(24, 20000, 12, 1),
    $lb->totalInterest(24, 20000, 12, declining_installment(24, 20000, 12, 1), 1, 1)
);
assert_quote(
    'declining weekly 50000/8/18',
    18, 50000, 8, 1, 2,
    declining_installment(18, 50000, 8, 2),
    $lb->totalInterest(18, 50000, 8, declining_installment(18, 50000, 8, 2), 1, 2)
);

// The formula itself has to survive the overrun guard across the products
// the release poster knows how to schedule.
$matrix_fail = 0;
foreach (array(array(1, 1), array(2, 1), array(1, 2), array(2, 2)) as $pair) {
    foreach (array(1, 2, 3, 6, 12, 24) as $term) {
        foreach (array(5000, 20000, 100000) as $principal) {
            foreach (array(6, 12, 18, 24, 36) as $rate) {
                $quote = $lb->quote_contract($rate, $principal, $term, $pair[0], $pair[1], 'MX');
                if (empty($quote['ok'])) {
                    $matrix_fail++;
                    echo "FAIL matrix method={$pair[0]} interval={$pair[1]} term=$term principal=$principal rate=$rate reason={$quote['reason']}\n";
                }
            }
        }
    }
}
check('flat and declining quotes amortise across terms', $matrix_fail === 0);

// LN219 as stored: edit locked, not disbursed, no schedule, stale installment.
$ln219 = array(
    'LID' => 'LN219',
    'disburse' => 0,
    'edit' => 1,
    'installment_amount' => 12376.05,
    'rate' => 24,
    'term' => 2,
    'principal' => 20000,
    'interest_method' => 2,
    'interval' => 1,
);
$same_terms = array(
    'rate' => 24,
    'principal' => 20000,
    'term' => 2,
    'interest_method' => 2,
    'interval' => 1,
);
check(
    'LN219 stored installment does not amortise',
    $lb->stored_contract_amortises(12376.05, 24, 2, 20000, 2, 1, 'LN219') === false
);
$stale_schedule = $lb->create_repayment_schedule(12376.05, 24, 2, '2026-01-01', 20000, 'LN219', 1, 1);
$stale_overrun = $lb->schedule_overrun($stale_schedule, 20000);
check('stale diminishing schedule is refused', empty($stale_overrun['ok']));
money_is('stale diminishing principal total', $stale_overrun['total_principle'], 24191.62);

$resaved = $lb->prepare_edited_contract($ln219, 0, $same_terms);
check('re-saving LN219 is allowed', !empty($resaved['ok']));
money_is('re-saved LN219 installment', $resaved['installment_amount'], 10400.00);
money_is('re-saved LN219 interest', $resaved['total_interest_amount'], 800.00);
money_is('re-saved LN219 total', $resaved['total_loan'], 20800.00);
check('re-saved LN219 installment is not the stale 12376.05', abs($resaved['installment_amount'] - 12376.05) > 1);
check(
    're-saved LN219 would post',
    $lb->stored_contract_amortises($resaved['installment_amount'], 24, 2, 20000, 2, 1, 'LN219')
);

// A tampered installment is not an input. Changing the term still uses the formula.
$longer = $same_terms;
$longer['term'] = 6;
$edited_term = $lb->prepare_edited_contract($ln219, 0, $longer);
check('editing the term is allowed while the stored schedule does not amortise', !empty($edited_term['ok']));
money_is('edited term installment', $edited_term['installment_amount'], 3733.33);
check(
    'edited term amortises',
    $lb->stored_contract_amortises($edited_term['installment_amount'], 24, 6, 20000, 2, 1, 'LN219')
);

$smaller = $same_terms;
$smaller['principal'] = 10000;
$edited_principal = $lb->prepare_edited_contract($ln219, 0, $smaller);
check('editing the principal is allowed', !empty($edited_principal['ok']));
money_is('edited principal installment', $edited_principal['installment_amount'], 5200.00);

$cheaper = $same_terms;
$cheaper['rate'] = 12;
$edited_rate = $lb->prepare_edited_contract($ln219, 0, $cheaper);
check('editing the rate is allowed', !empty($edited_rate['ok']));
money_is('edited rate installment', $edited_rate['installment_amount'], 10200.00);

$diminishing = $same_terms;
$diminishing['interest_method'] = 1;
$edited_product = $lb->prepare_edited_contract($ln219, 0, $diminishing);
check('changing to a declining-balance product is allowed', !empty($edited_product['ok']));
money_is('declining product installment', $edited_product['installment_amount'], declining_installment(24, 20000, 2, 1));
check(
    'declining product amortises',
    $lb->stored_contract_amortises($edited_product['installment_amount'], 24, 2, 20000, 1, 1, 'LN219')
);

// Already disbursed, already scheduled, or already a healthy locked loan: do not write.
$disbursed = $ln219;
$disbursed['disburse'] = 1;
$locked_disbursed = $lb->prepare_edited_contract($disbursed, 0, $same_terms);
check('a disbursed loan is not rewritten', empty($locked_disbursed['ok']) && $locked_disbursed['reason'] === 'locked');
check('a disbursed refusal carries no new installment', !array_key_exists('installment_amount', $locked_disbursed));

$scheduled = $lb->prepare_edited_contract($ln219, 4, $same_terms);
check('a loan that already has a schedule is not rewritten', empty($scheduled['ok']) && $scheduled['reason'] === 'locked');

$healthy = $lb->quote_contract(24, 20000, 2, 2, 1, 'OK');
$healthy_stored = $ln219;
$healthy_stored['installment_amount'] = $healthy['installment_amount'];
$healthy_stored['edit'] = 1;
$healthy_locked = $lb->prepare_edited_contract($healthy_stored, 0, $same_terms);
check('a healthy evaluated loan stays locked', empty($healthy_locked['ok']) && $healthy_locked['reason'] === 'locked');

$open = $healthy_stored;
$open['edit'] = 0;
$open_save = $lb->prepare_edited_contract($open, 0, $same_terms);
check('an application still being prepared can be saved', !empty($open_save['ok']));
money_is('unchanged application installment stays 10400', $open_save['installment_amount'], 10400.00);

$posted_open = $open;
$posted_open['disburse'] = 1;
$posted_open_locked = $lb->prepare_edited_contract($posted_open, 0, $smaller);
check('a disbursed loan stays locked even when edit is still 0', empty($posted_open_locked['ok']) && $posted_open_locked['reason'] === 'locked');

// Bad terms are rejected instead of stored.
$zero = $lb->quote_contract(0, 20000, 12, 1, 1, 'Z');
check('declining balance at 0% is rejected', empty($zero['ok']) && $zero['reason'] === 'zero_rate');
$flat_zero = $lb->quote_contract(0, 20000, 4, 2, 1, 'FZ');
check('flat interest at 0% is a straight principal split', !empty($flat_zero['ok']));
money_is('flat 0% installment', $flat_zero['installment_amount'], 5000.00);
$missing = $lb->quote_contract(24, 0, 2, 2, 1, 'E');
check('a zero principal is rejected', empty($missing['ok']) && $missing['reason'] === 'incomplete');
$no_interval = $lb->quote_contract(24, 20000, 2, 2, 9, 'I');
check('an unknown interval is rejected', empty($no_interval['ok']) && $no_interval['reason'] === 'no_interval');

// Loan List Edit button: same unlock rule as the edit page.
function list_shows($label, $disburse, $edit, $schedule_rows, $installment, $method, $expected) {
    global $lb;
    $visible = $lb->loan_list_shows_edit($disburse, $edit, $schedule_rows, $installment, 24, 2, 20000, $method, 1);
    check($label, $visible === $expected);
}
list_shows('LN219 list shows Edit', 0, 1, 0, 12376.05, 2, true);
list_shows('open application list shows Edit', 0, 0, 0, 10400.00, 2, true);
list_shows('open application with a stale installment still shows Edit', 0, 0, 0, 12376.05, 2, true);
list_shows('healthy evaluated loan hides Edit', 0, 1, 0, 10400.00, 2, false);
list_shows('disbursed stale loan hides Edit', 1, 1, 0, 12376.05, 2, false);
list_shows('disbursed application hides Edit', 1, 0, 0, 10400.00, 2, false);
list_shows('unscheduled is required: a stale loan with a schedule hides Edit', 0, 1, 2, 12376.05, 2, false);
list_shows('an open application that already has a schedule hides Edit', 0, 0, 3, 10400.00, 2, false);
list_shows('declining stale installment shows Edit', 0, 1, 0, 12376.05, 1, true);
list_shows('declining healthy installment hides Edit', 0, 1, 0, 10300.99, 1, false);

$controller = file_get_contents(dirname(__DIR__) . '/application/controllers/loan.php');
check('loan edit no longer writes total_interest_amount with a trailing tab', strpos($controller, "total_interest_amount\t") === false);
check('loan edit no longer writes total_loan with a trailing tab', strpos($controller, "total_loan\t") === false);
$list_view = file_get_contents(dirname(__DIR__) . '/application/views/loan/viewloanlist.php');
$member_list = file_get_contents(dirname(__DIR__) . '/application/views/loan/member_loan_list.php');
check('loan list Edit button uses show_loan_edit', strpos($list_view, 'show_loan_edit') !== false);
check('loan list Edit button is not gated only on edit == 0', strpos($list_view, 'if ($value->edit == 0)') === false);
check('member loan list Edit button uses show_loan_edit', strpos($member_list, 'show_loan_edit') !== false);
check('member loan list Edit button is not gated only on edit == 0', strpos($member_list, 'if ($value->edit == 0)') === false);

if ($failures > 0) {
    echo "\n$failures failed\n";
    exit(1);
}
echo "\nall passed\n";
exit(0);
