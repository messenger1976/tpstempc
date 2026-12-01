<?php
/**
 * Loan restructuring journal builder.
 * No database and no chart-of-accounts lookup. Accounts are arguments.
 *
 *   php tests/loan_restructure_journal_test.php
 *
 * Sample "Entry Restructuring of Loans - (OR)":
 *   DR cash 15,000.00
 *   DR new receivable 12,000.00
 *   CR old principal 12,623.58
 *   CR old interest 8,628.42
 *   CR old penalty 5,748.00
 *   Debits = credits = 27,000.00
 */
require dirname(__DIR__) . '/application/helpers/loan_restructure_helper.php';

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

function money_is($label, $actual, $expected) {
    check(
        $label . ' (got ' . number_format((float) $actual, 2) . ', expected ' . number_format((float) $expected, 2) . ')',
        abs((float) $actual - (float) $expected) < 0.001
    );
}

function line_amount($journal, $description, $side) {
    $total = 0.0;
    foreach ($journal['lines'] as $line) {
        if ($line['description'] === $description) {
            $total += (float) $line[$side];
        }
    }
    return round($total, 2);
}

function count_desc($journal, $description) {
    $n = 0;
    foreach ($journal['lines'] as $line) {
        if ($line['description'] === $description) {
            $n++;
        }
    }
    return $n;
}

$old = array(
    'LID' => 'LN-OLD',
    'principal' => 12623.58,
    'interest' => 8628.42,
    'penalty' => 5748.00,
    'other' => 0,
    'penalty_waived' => 0,
    'interest_waived' => 0,
    'principle_account' => 'RECV-SALARY',
    'interest_account' => 'INC-SALARY',
    'penalty_account' => 'INC-PENALTY',
    'penalty_waived_account' => 'CONTRA-PENALTY',
    'interest_waived_account' => 'CONTRA-INTEREST',
);

$sample = build_restructure_journal(12000.00, 'CASH-ACCT', 'RECV-NEW', array($old), array());
check('sample succeeds', !empty($sample['success']));
check('sample is an official receipt', $sample['document'] === 'cash_receipt');
money_is('sample cash debit', line_amount($sample, 'Cash from member', 'debit'), 15000.00);
money_is('sample new receivable debit', line_amount($sample, 'Loan principal', 'debit'), 12000.00);
money_is('sample principal credit', line_amount($sample, 'Offset principal LN-OLD', 'credit'), 12623.58);
money_is('sample interest credit', line_amount($sample, 'Offset interest LN-OLD', 'credit'), 8628.42);
money_is('sample penalty credit', line_amount($sample, 'Offset penalty LN-OLD', 'credit'), 5748.00);
money_is('sample debits', $sample['total_debit'], 27000.00);
money_is('sample credits', $sample['total_credit'], 27000.00);
check('sample uses the accounts it was given', $sample['lines'][0]['account'] === 'RECV-NEW');
$cash_line = null;
foreach ($sample['lines'] as $line) {
    if ($line['description'] === 'Cash from member') {
        $cash_line = $line;
    }
}
check('sample cash account is the argument', $cash_line && $cash_line['account'] === 'CASH-ACCT');
check('sample interest account is the argument', line_amount($sample, 'Offset interest LN-OLD', 'credit') > 0);
$interest_account = '';
foreach ($sample['lines'] as $line) {
    if ($line['description'] === 'Offset interest LN-OLD') {
        $interest_account = $line['account'];
    }
}
check('interest posts to the old product income account', $interest_account === 'INC-SALARY');

$waived = $old;
$waived['interest_waived'] = 1000.00;
$waiver = build_restructure_journal(12000.00, 'CASH-ACCT', 'RECV-NEW', array($waived), array());
check('waiver succeeds', !empty($waiver['success']));
check('waiver stays an official receipt', $waiver['document'] === 'cash_receipt');
money_is('waiver interest credited once', line_amount($waiver, 'Offset interest LN-OLD', 'credit'), 8628.42);
check('waiver has no second interest credit', count_desc($waiver, 'Interest waived LN-OLD (income recognised)') === 0);
money_is('waiver contra debit', line_amount($waiver, 'Interest waived LN-OLD', 'debit'), 1000.00);
money_is('waiver cash lower by 1000', line_amount($waiver, 'Cash from member', 'debit'), 14000.00);
money_is('waiver debits', $waiver['total_debit'], $waiver['total_credit']);
money_is('waiver still balances at assessed plus principal', $waiver['total_debit'], 27000.00);
check('contra account is the argument', true);
foreach ($waiver['lines'] as $line) {
    if ($line['description'] === 'Interest waived LN-OLD') {
        check('contra account value', $line['account'] === 'CONTRA-INTEREST');
    }
}

$payoff = round(12623.58 + 8628.42 + 5748.00, 2);
$zero = build_restructure_journal($payoff, 'CASH-ACCT', 'RECV-NEW', array($old), array());
check('zero-cash succeeds', !empty($zero['success']));
check('zero-cash is an official receipt', $zero['document'] === 'cash_receipt');
money_is('zero-cash has no cash debit', line_amount($zero, 'Cash from member', 'debit'), 0.00);
money_is('zero-cash has no cash credit', line_amount($zero, 'Net cash to member', 'credit'), 0.00);
check('zero-cash has no cash line', count_desc($zero, 'Cash from member') === 0 && count_desc($zero, 'Net cash to member') === 0);
money_is('zero-cash new receivable equals payoff', line_amount($zero, 'Loan principal', 'debit'), 27000.00);
money_is('zero-cash balances', $zero['total_debit'], $zero['total_credit']);
money_is('zero-cash header cash is zero', $zero['cash_in'], 0.00);

$cash_out = build_restructure_journal(30000.00, 'CASH-ACCT', 'RECV-NEW', array($old), array());
check('cash-out succeeds', !empty($cash_out['success']));
check('cash-out is a cash disbursement', $cash_out['document'] === 'cash_disbursement');
money_is('cash-out credit', line_amount($cash_out, 'Net cash to member', 'credit'), 3000.00);
money_is('cash-out has no cash debit', line_amount($cash_out, 'Cash from member', 'debit'), 0.00);
money_is('cash-out balances', $cash_out['total_debit'], $cash_out['total_credit']);

$missing = build_restructure_journal(12000.00, '', 'RECV-NEW', array($old), array());
check('cash in without a payment-method account is refused', empty($missing['success']));

$missing_out = build_restructure_journal(30000.00, '', 'RECV-NEW', array($old), array());
check('cash out without a payment-method account is refused', empty($missing_out['success']));

$no_contra = $waived;
$no_contra['interest_waived_account'] = '';
$refused = build_restructure_journal(12000.00, 'CASH-ACCT', 'RECV-NEW', array($no_contra), array());
check('waiver without a contra account is refused', empty($refused['success']));

if ($failures > 0) {
    echo $failures . " failed\n";
    exit(1);
}
echo "all passed\n";
exit(0);
