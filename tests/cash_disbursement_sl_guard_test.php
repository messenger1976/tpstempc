<?php
/**
 * Cash disbursement subsidiary-ledger links and the pre-GL guard.
 * No database and no network.
 *
 *   php tests/cash_disbursement_sl_guard_test.php
 *
 * Covers savings (21110 Special, 21120 MSO), Capital Build Up, Paid-up
 * Capital / share capital (30130), and loan receivable lines.
 */
require dirname(__DIR__) . '/application/helpers/cash_disbursement_sl_helper.php';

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

function catalog() {
    return cd_sl_catalog(
        array('21110', '21120', '21130'),
        '25100',
        array('30130'),
        array('11210', '11220')
    );
}

function member_context($overrides = array()) {
    $context = array(
        'member_linked' => true,
        'member_pid' => 'PID-1',
        'member_id' => 'M-1',
        'member_name' => 'JULUIS MAESTRE',
        'is_loan_release' => true,
        'is_reversal' => false,
        'cancelled' => false,
        'savings_by_coa' => array(
            '21110' => array('SA-SPECIAL-1'),
            '21120' => array('SA-MSO-1'),
        ),
        'cbu_open' => true,
        'share_configured' => true,
        'share_balance' => 500,
    );
    foreach ($overrides as $key => $value) {
        $context[$key] = $value;
    }
    return $context;
}

function line($account, $debit, $credit, $extra = array()) {
    $row = array(
        'account' => $account,
        'debit' => $debit,
        'credit' => $credit,
        'description' => isset($extra['description']) ? $extra['description'] : $account,
        'savings_account' => isset($extra['savings_account']) ? $extra['savings_account'] : '',
        'link_type' => isset($extra['link_type']) ? $extra['link_type'] : '',
        'member_pid' => isset($extra['member_pid']) ? $extra['member_pid'] : '',
        'member_id' => isset($extra['member_id']) ? $extra['member_id'] : '',
    );
    return $row;
}

function joined_errors($decision) {
    return implode("\n", $decision['errors']);
}

function sl_kinds($decision) {
    $kinds = array();
    foreach ($decision['sl'] as $op) {
        $kinds[] = $op['kind'] . ':' . $op['gl_account'] . ':' . $op['direction'] . ':' . number_format($op['amount'], 2, '.', '');
    }
    return $kinds;
}

echo "Edit keeps the savings link on the loan release worksheet\n";
$edited = cd_sl_prepare_lines(array(
    line('11210', 1000, 0),
    line('21120', 0, 200, array('savings_account' => 'SA-MSO-1', 'description' => 'MSO')),
    line('21110', 0, 50, array('savings_account' => 'SA-SPECIAL-1')),
    line('30130', 0, 100),
    line('25100', 0, 25),
    line('11110', 0, 625, array('savings_account' => 'SHOULD-CLEAR')),
), catalog(), array('pid' => 'PID-1', 'member_id' => 'M-1'));
$rows = cd_sl_loan_gl_rows($edited);
check('five amount lines are stored', count($rows) === 6);
check('loan principal does not keep a savings link', $rows[0]['savings_account'] === null && $rows[0]['link_type'] === null);
check('MSO line keeps SA-MSO-1', $rows[1]['account'] === '21120' && $rows[1]['savings_account'] === 'SA-MSO-1' && $rows[1]['credit'] === 200.0);
check('MSO line stores the member', $rows[1]['link_type'] === 'savings' && $rows[1]['member_pid'] === 'PID-1' && $rows[1]['member_id'] === 'M-1');
check('Special line keeps SA-SPECIAL-1', $rows[2]['savings_account'] === 'SA-SPECIAL-1');
check('paid-up capital is linked to the member, not wiped', $rows[3]['account'] === '30130' && $rows[3]['link_type'] === 'share' && $rows[3]['savings_account'] === null && $rows[3]['member_pid'] === 'PID-1');
check('CBU is linked to the member', $rows[4]['account'] === '25100' && $rows[4]['link_type'] === 'cbu' && $rows[4]['member_id'] === 'M-1');
check('cash line does not keep a stale savings link', $rows[5]['account'] === '11110' && $rows[5]['savings_account'] === null && $rows[5]['link_type'] === null);

$relinked = cd_sl_prepare_lines(array(
    line('21120', 0, 250, array('savings_account' => 'SA-MSO-2')),
), catalog(), array('pid' => 'PID-1', 'member_id' => 'M-1'));
$relinked_rows = cd_sl_loan_gl_rows($relinked);
check('editing the link replaces the savings account and the amount', $relinked_rows[0]['savings_account'] === 'SA-MSO-2' && $relinked_rows[0]['credit'] === 250.0);

echo "Overlay restores a link the journal row lost\n";
$overlaid = cd_sl_overlay_links(
    array(
        line('21120', 0, 200),
        line('21120', 0, 200),
        line('30130', 0, 100),
    ),
    array(
        line('21120', 0, 200, array('savings_account' => 'SA-MSO-1', 'link_type' => 'savings', 'member_pid' => 'PID-1', 'member_id' => 'M-1')),
        line('30130', 0, 100, array('link_type' => 'share', 'member_pid' => 'PID-1', 'member_id' => 'M-1')),
    )
);
check('first MSO line takes the only source link', $overlaid[0]['savings_account'] === 'SA-MSO-1');
check('second MSO line is not given the same link twice', $overlaid[1]['savings_account'] === '');
check('share link is restored onto the journal line', $overlaid[2]['link_type'] === 'share' && $overlaid[2]['member_pid'] === 'PID-1');

echo "Pre-GL guard for savings\n";
$no_mso = cd_sl_posting_decision(false, array(
    line('11210', 1000, 0),
    line('21120', 0, 200),
    line('11110', 0, 800),
), catalog(), member_context(array(
    'savings_by_coa' => array('21110' => array('SA-SPECIAL-1')),
)));
check('blank 21120 with no MSO account blocks posting', $no_mso['action'] === 'block' && $no_mso['gl'] === array() && $no_mso['sl'] === array());
check('blank 21120 tells the user to create the savings account', strpos(joined_errors($no_mso), 'Create a savings account') !== false && strpos(joined_errors($no_mso), '21120') !== false && strpos(joined_errors($no_mso), 'JULUIS MAESTRE') !== false);
check('create message does not ask them to link an account that does not exist', strpos(joined_errors($no_mso), 'Link the savings account') === false);

$unlink_mso = cd_sl_posting_decision(false, array(
    line('21120', 0, 200),
), catalog(), member_context());
check('blank 21120 with an MSO account blocks posting', $unlink_mso['action'] === 'block');
check('blank 21120 tells the user to link the savings account', strpos(joined_errors($unlink_mso), 'Link the savings account') !== false && strpos(joined_errors($unlink_mso), '21120') !== false);
check('link message does not tell them to create another account', strpos(joined_errors($unlink_mso), 'Create a savings account') === false);

$no_special = cd_sl_posting_decision(false, array(
    line('21110', 0, 50),
), catalog(), member_context(array('savings_by_coa' => array())));
check('blank 21110 with no Special account requires creation', $no_special['action'] === 'block' && strpos(joined_errors($no_special), 'Create a savings account') !== false && strpos(joined_errors($no_special), '21110') !== false);

$unlink_special = cd_sl_posting_decision(false, array(
    line('21110', 0, 50),
), catalog(), member_context());
check('blank 21110 with a Special account requires a link', $unlink_special['action'] === 'block' && strpos(joined_errors($unlink_special), 'Link the savings account') !== false);

$wrong = cd_sl_posting_decision(false, array(
    line('21120', 0, 200, array('savings_account' => 'SA-OTHER')),
), catalog(), member_context());
check('a savings account that is not this member is rejected', $wrong['action'] === 'block' && strpos(joined_errors($wrong), 'SA-OTHER') !== false);

$need_member = cd_sl_posting_decision(false, array(
    line('21120', 0, 200),
), catalog(), member_context(array(
    'member_linked' => false,
    'member_pid' => '',
    'is_loan_release' => false,
)));
check('savings on a supplier disbursement asks for a member', $need_member['action'] === 'block' && strpos(joined_errors($need_member), 'Paid To: Member or Loan Release') !== false);

echo "Posting a linked savings line updates GL and the savings sub-ledger together\n";
$posted_mso = cd_sl_posting_decision(false, array(
    line('11210', 1000, 0),
    line('21120', 0, 200, array('savings_account' => 'SA-MSO-1')),
    line('40130', 0, 10),
    line('11110', 0, 790),
), catalog(), member_context());
check('linked 21120 is allowed to post', $posted_mso['action'] === 'post' && $posted_mso['ok'] === true);
check('GL still contains the 21120 credit', $posted_mso['gl'][1]['account'] === '21120' && $posted_mso['gl'][1]['credit'] === 200.0);
check('savings sub-ledger credit is the same 200 on SA-MSO-1', sl_kinds($posted_mso) === array('savings:21120:credit:200.00') && $posted_mso['sl'][0]['savings_account'] === 'SA-MSO-1');
check('filing fee is general ledger only', $posted_mso['gl'][2]['account'] === '40130');

$posted_special = cd_sl_posting_decision(false, array(
    line('21110', 75, 0, array('savings_account' => 'SA-SPECIAL-1')),
), catalog(), member_context());
check('linked 21110 debit posts GL and a savings debit', $posted_special['action'] === 'post' && sl_kinds($posted_special) === array('savings:21110:debit:75.00'));

$both = cd_sl_posting_decision(false, array(
    line('21110', 0, 50, array('savings_account' => 'SA-SPECIAL-1')),
    line('21120', 0, 200, array('savings_account' => 'SA-MSO-1')),
    line('21130', 0, 15, array('savings_account' => 'SA-OTHER-SAV')),
), catalog(), member_context(array(
    'savings_by_coa' => array(
        '21110' => array('SA-SPECIAL-1'),
        '21120' => array('SA-MSO-1'),
        '21130' => array('SA-OTHER-SAV'),
    ),
)));
check('each savings chart account posts once', sl_kinds($both) === array(
    'savings:21110:credit:50.00',
    'savings:21120:credit:200.00',
    'savings:21130:credit:15.00',
));

$again = cd_sl_posting_decision(true, array(
    line('21120', 0, 200, array('savings_account' => 'SA-MSO-1')),
), catalog(), member_context());
check('an already posted voucher is not posted again', $again['action'] === 'skip' && $again['gl'] === array() && $again['sl'] === array());

echo "Capital Build Up and Paid-up Capital\n";
$cbu_missing = cd_sl_posting_decision(false, array(
    line('25100', 0, 25),
), catalog(), member_context(array('cbu_open' => false)));
check('CBU without a member CBU account is blocked', $cbu_missing['action'] === 'block' && $cbu_missing['sl'] === array());
check('CBU message says to create the CBU account', strpos(joined_errors($cbu_missing), 'Create a Capital Build Up (CBU) account') !== false && strpos(joined_errors($cbu_missing), '25100') !== false);

$cbu_ok = cd_sl_posting_decision(false, array(
    line('25100', 0, 25),
), catalog(), member_context());
check('open CBU posts GL and the CBU sub-ledger', $cbu_ok['action'] === 'post' && $cbu_ok['gl'][0]['account'] === '25100' && sl_kinds($cbu_ok) === array('cbu:25100:credit:25.00'));
check('CBU post carries the member', $cbu_ok['sl'][0]['member_pid'] === 'PID-1' && $cbu_ok['sl'][0]['member_id'] === 'M-1');

$cbu_stranger = cd_sl_posting_decision(false, array(
    line('25100', 0, 25),
), catalog(), member_context(array('member_linked' => false, 'member_pid' => '', 'is_loan_release' => false)));
check('CBU without a member is blocked', $cbu_stranger['action'] === 'block' && strpos(joined_errors($cbu_stranger), 'Link this Cash Disbursement to the member') !== false);

$share_ok = cd_sl_posting_decision(false, array(
    line('30130', 0, 100),
), catalog(), member_context());
check('paid-up capital credit posts GL and the share sub-ledger', $share_ok['action'] === 'post' && $share_ok['gl'][0]['credit'] === 100.0 && sl_kinds($share_ok) === array('share:30130:credit:100.00'));

$share_stranger = cd_sl_posting_decision(false, array(
    line('30130', 0, 100),
), catalog(), member_context(array('member_linked' => false, 'member_pid' => '', 'is_loan_release' => false)));
check('paid-up capital without a member is blocked', $share_stranger['action'] === 'block' && strpos(joined_errors($share_stranger), 'Paid-up Capital') !== false);

$share_setup = cd_sl_posting_decision(false, array(
    line('30130', 0, 100),
), catalog(), member_context(array('share_configured' => false)));
check('paid-up capital without share settings is blocked', $share_setup['action'] === 'block' && strpos(joined_errors($share_setup), 'cost per share') !== false);

$share_refund_missing = cd_sl_posting_decision(false, array(
    line('30130', 80, 0),
), catalog(), member_context(array('share_balance' => 0)));
check('share refund with no balance is blocked', $share_refund_missing['action'] === 'block' && strpos(joined_errors($share_refund_missing), 'no share balance') !== false);

$share_refund_short = cd_sl_posting_decision(false, array(
    line('30130', 800, 0),
), catalog(), member_context(array('share_balance' => 500)));
check('share refund above the balance is blocked', $share_refund_short['action'] === 'block' && strpos(joined_errors($share_refund_short), 'less than the refund') !== false);

$share_refund = cd_sl_posting_decision(false, array(
    line('30130', 80, 0),
), catalog(), member_context());
check('share refund within balance posts a share debit', $share_refund['action'] === 'post' && sl_kinds($share_refund) === array('share:30130:debit:80.00'));

$custom_share = cd_sl_posting_decision(false, array(
    line('30131', 0, 40),
), cd_sl_catalog(array('21110'), '25100', cd_sl_share_accounts(array('30131')), array()), member_context());
check('an extra paid-up share chart account uses the share sub-ledger', $custom_share['action'] === 'post' && sl_kinds($custom_share) === array('share:30131:credit:40.00'));

echo "Loan receivable and ordinary lines\n";
$loan_release = cd_sl_posting_decision(false, array(
    line('11210', 1000, 0),
    line('11220', 0, 300),
    line('40120', 0, 15),
    line('21291', 0, 5),
), catalog(), member_context());
check('loan release receivable lines post with release finalization', $loan_release['action'] === 'post' && $loan_release['loan_sl'] === 'release_finalize');
check('loan receivable is not a second savings or share post', $loan_release['sl'] === array());
check('service fee and insurance stay general ledger only', count($loan_release['gl']) === 4);

$loan_other = cd_sl_posting_decision(false, array(
    line('11210', 1000, 0),
), catalog(), member_context(array('is_loan_release' => false)));
check('loan receivable outside a loan release is blocked', $loan_other['action'] === 'block' && $loan_other['gl'] === array() && strpos(joined_errors($loan_other), 'loan receivable') !== false);

$plain = cd_sl_posting_decision(false, array(
    line('60100', 40, 0),
    line('11110', 0, 40),
), catalog(), member_context(array('is_loan_release' => false, 'member_linked' => false, 'member_pid' => '')));
check('non-subsidiary lines post with no sub-ledger', $plain['action'] === 'post' && count($plain['gl']) === 2 && $plain['sl'] === array() && $plain['loan_sl'] === '');

$cancelled = cd_sl_posting_decision(false, array(
    line('21120', 0, 200),
), catalog(), member_context(array('cancelled' => true)));
check('a cancelled disbursement does not post', $cancelled['action'] === 'post' && $cancelled['gl'] === array() && $cancelled['sl'] === array());

echo "Reversal of an old unlinked line does not invent a sub-ledger\n";
$reverse_old = cd_sl_posting_decision(false, array(
    line('21120', 200, 0),
), catalog(), member_context(array('is_reversal' => true, 'savings_by_coa' => array())));
check('reversal of an unlinked savings line still reverses GL', $reverse_old['action'] === 'post' && count($reverse_old['gl']) === 1 && $reverse_old['sl'] === array());

$reverse_linked = cd_sl_posting_decision(false, array(
    line('21120', 200, 0, array('savings_account' => 'SA-MSO-1')),
    line('30130', 100, 0),
    line('25100', 25, 0),
), catalog(), member_context(array('is_reversal' => true)));
check('reversal of linked lines reverses each sub-ledger', sl_kinds($reverse_linked) === array(
    'savings:21120:debit:200.00',
    'share:30130:debit:100.00',
    'cbu:25100:debit:25.00',
));

echo "Share split matches the refund screen\n";
$parts = cd_sl_share_split(250, 100);
check('250 at 100 per share is 2 shares and remainder 50', $parts[0] === 2 && (float) $parts[1] === 50.0);

if ($failures > 0) {
    echo "\n$failures failed\n";
    exit(1);
}
echo "\nAll cash disbursement subsidiary-ledger checks passed\n";
exit(0);
