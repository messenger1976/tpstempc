<?php
/**
 * Cash disbursement subsidiary-ledger links.
 *
 * Member sub-ledgers that a Cash Disbursement or Loan Release can move:
 *   - Savings (saving_account_type.account_setup, including 21110 and 21120)
 *     -> members_account + savings_transaction
 *   - Capital Build Up (contribution_global.capital_build_up_account)
 *     -> members_contribution + contribution_transaction
 *   - Paid-up Capital / Share Capital (loan deduction paid_up_share, default 30130)
 *     -> members_share + share_transaction
 *   - Loan receivable (loan_product.loan_principle_account) on a Loan Release
 *     -> loan schedule and offset settlement inside release finalization
 *
 * A line on one of those chart accounts must not reach the general ledger
 * unless the matching subsidiary ledger is updated in the same posting.
 * Filing fees, service fees, and insurance are not member sub-ledgers.
 *
 * PHP 7.4 compatible. No database access.
 */

if (!function_exists('cd_sl_unique_codes')) {
    function cd_sl_unique_codes($codes) {
        $out = array();
        if (!is_array($codes)) {
            return $out;
        }
        foreach ($codes as $code) {
            $code = trim((string) $code);
            if ($code === '' || in_array($code, $out, true)) {
                continue;
            }
            $out[] = $code;
        }
        return $out;
    }
}

if (!function_exists('cd_sl_share_accounts')) {
    /**
     * Paid-up share chart accounts that post to the member share sub-ledger.
     * Always includes the loan-release deduction account (default 30130).
     *
     * @param array $extra
     * @return array
     */
    function cd_sl_share_accounts($extra = array()) {
        // 30300 = Deposit for Share Capital Subscription (member share deposits).
        // 30130 stays classified as CBU first when it is the configured CBU account.
        $codes = array('30130', '30300');
        if (function_exists('loan_disbursement_default_deductions')) {
            foreach (loan_disbursement_default_deductions() as $ded) {
                if (isset($ded['key']) && $ded['key'] === 'paid_up_share' && !empty($ded['account'])) {
                    $codes[] = $ded['account'];
                }
            }
        }
        if (is_array($extra)) {
            foreach ($extra as $code) {
                $codes[] = $code;
            }
        }
        return cd_sl_unique_codes($codes);
    }
}

if (!function_exists('cd_sl_catalog')) {
    /**
     * @param array $savings_coas
     * @param string $cbu_account
     * @param array $share_accounts
     * @param array $loan_receivable_coas
     * @return array
     */
    function cd_sl_catalog($savings_coas, $cbu_account, $share_accounts, $loan_receivable_coas) {
        return array(
            'savings' => cd_sl_unique_codes($savings_coas),
            'cbu' => trim((string) $cbu_account),
            'share' => cd_sl_unique_codes($share_accounts),
            'loan_receivable' => cd_sl_unique_codes($loan_receivable_coas),
        );
    }
}

if (!function_exists('cd_sl_kind')) {
    /**
     * savings, then CBU, then share, then loan receivable.
     *
     * @param string $account
     * @param array $catalog
     * @return string
     */
    function cd_sl_kind($account, $catalog) {
        $account = trim((string) $account);
        if ($account === '' || !is_array($catalog)) {
            return '';
        }
        $savings = isset($catalog['savings']) ? $catalog['savings'] : array();
        if (in_array($account, $savings, true)) {
            return 'savings';
        }
        $cbu = isset($catalog['cbu']) ? trim((string) $catalog['cbu']) : '';
        if ($cbu !== '' && $account === $cbu) {
            return 'cbu';
        }
        $share = isset($catalog['share']) ? $catalog['share'] : array();
        if (in_array($account, $share, true)) {
            return 'share';
        }
        $loans = isset($catalog['loan_receivable']) ? $catalog['loan_receivable'] : array();
        if (in_array($account, $loans, true)) {
            return 'loan';
        }
        return '';
    }
}

if (!function_exists('cd_sl_normalize_line')) {
    function cd_sl_normalize_line($line) {
        if (is_object($line)) {
            $line = get_object_vars($line);
        }
        if (!is_array($line)) {
            $line = array();
        }
        $debit = isset($line['debit']) ? (float) $line['debit'] : 0;
        $credit = isset($line['credit']) ? (float) $line['credit'] : 0;
        if ($debit <= 0 && $credit <= 0 && isset($line['amount'])) {
            $credit = (float) $line['amount'];
        }
        return array(
            'account' => isset($line['account']) ? trim((string) $line['account']) : '',
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'description' => isset($line['description']) ? (string) $line['description'] : '',
            'savings_account' => isset($line['savings_account']) ? trim((string) $line['savings_account']) : '',
            'link_type' => isset($line['link_type']) ? strtolower(trim((string) $line['link_type'])) : '',
            'member_pid' => isset($line['member_pid']) ? trim((string) $line['member_pid']) : '',
            'member_id' => isset($line['member_id']) ? trim((string) $line['member_id']) : '',
        );
    }
}

if (!function_exists('cd_sl_line_has_amount')) {
    function cd_sl_line_has_amount($line) {
        $debit = isset($line['debit']) ? (float) $line['debit'] : 0;
        $credit = isset($line['credit']) ? (float) $line['credit'] : 0;
        return $debit > 0.009 || $credit > 0.009;
    }
}

if (!function_exists('cd_sl_line_direction')) {
    /**
     * A line with both sides uses the debit, matching the loan-release poster.
     *
     * @return array direction, amount
     */
    function cd_sl_line_direction($line) {
        $debit = isset($line['debit']) ? (float) $line['debit'] : 0;
        $credit = isset($line['credit']) ? (float) $line['credit'] : 0;
        if ($debit > 0.009) {
            return array('debit', round($debit, 2));
        }
        return array('credit', round($credit, 2));
    }
}

if (!function_exists('cd_sl_blank_to_null')) {
    function cd_sl_blank_to_null($value) {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}

if (!function_exists('cd_sl_prepare_lines')) {
    /**
     * Keep a savings link, and stamp CBU / share lines with the disbursement member
     * so an edit does not drop the subsidiary-ledger link.
     *
     * @param array $lines
     * @param array $catalog
     * @param array $member pid, member_id
     * @return array
     */
    function cd_sl_prepare_lines($lines, $catalog, $member) {
        $pid = isset($member['pid']) ? trim((string) $member['pid']) : '';
        $mid = isset($member['member_id']) ? trim((string) $member['member_id']) : '';
        $out = array();
        if (!is_array($lines)) {
            return $out;
        }
        foreach ($lines as $raw) {
            $line = cd_sl_normalize_line($raw);
            $kind = cd_sl_kind($line['account'], $catalog);
            if ($kind === 'savings') {
                $line['link_type'] = ($line['savings_account'] !== '') ? 'savings' : '';
                if ($pid !== '') {
                    $line['member_pid'] = $pid;
                    $line['member_id'] = $mid;
                }
            } elseif ($kind === 'cbu') {
                $line['savings_account'] = '';
                if ($pid !== '') {
                    $line['link_type'] = 'cbu';
                    $line['member_pid'] = $pid;
                    $line['member_id'] = $mid;
                }
            } elseif ($kind === 'share') {
                $line['savings_account'] = '';
                if ($pid !== '') {
                    $line['link_type'] = 'share';
                    $line['member_pid'] = $pid;
                    $line['member_id'] = $mid;
                }
            } elseif ($kind === 'loan') {
                $line['savings_account'] = '';
                $line['link_type'] = '';
            } else {
                $line['savings_account'] = '';
                $line['link_type'] = '';
                $line['member_pid'] = '';
                $line['member_id'] = '';
            }
            $out[] = $line;
        }
        return $out;
    }
}

if (!function_exists('cd_sl_loan_gl_rows')) {
    /**
     * Rows written to loan_disbursement_gl_items. Blank links stay NULL
     * instead of being wiped only when the caller forgot the field.
     *
     * @param array $lines already prepared
     * @return array
     */
    function cd_sl_loan_gl_rows($lines) {
        $rows = array();
        if (!is_array($lines)) {
            return $rows;
        }
        foreach ($lines as $raw) {
            $line = cd_sl_normalize_line($raw);
            if ($line['account'] === '' || !cd_sl_line_has_amount($line)) {
                continue;
            }
            $rows[] = array(
                'account' => $line['account'],
                'debit' => $line['debit'],
                'credit' => $line['credit'],
                'description' => $line['description'] !== '' ? $line['description'] : null,
                'savings_account' => cd_sl_blank_to_null($line['savings_account']),
                'link_type' => cd_sl_blank_to_null($line['link_type']),
                'member_pid' => cd_sl_blank_to_null($line['member_pid']),
                'member_id' => cd_sl_blank_to_null($line['member_id']),
            );
        }
        return $rows;
    }
}

if (!function_exists('cd_sl_overlay_links')) {
    /**
     * Fill a blank link on $lines from the first unused source line with the
     * same account and amount. Used when the journal row was saved before the
     * column existed and the cash disbursement (or loan worksheet) still has the link.
     *
     * @param array $lines
     * @param array $source_lines
     * @return array
     */
    function cd_sl_overlay_links($lines, $source_lines) {
        $used = array();
        $out = array();
        if (!is_array($lines)) {
            return $out;
        }
        if (!is_array($source_lines)) {
            $source_lines = array();
        }
        foreach ($lines as $raw) {
            $line = cd_sl_normalize_line($raw);
            $blank = ($line['savings_account'] === '' && $line['link_type'] === '');
            if ($blank) {
                foreach ($source_lines as $i => $src_raw) {
                    if (isset($used[$i])) {
                        continue;
                    }
                    $src = cd_sl_normalize_line($src_raw);
                    if ($src['account'] !== $line['account']) {
                        continue;
                    }
                    if (abs($src['debit'] - $line['debit']) > 0.009 || abs($src['credit'] - $line['credit']) > 0.009) {
                        continue;
                    }
                    if ($src['savings_account'] === '' && $src['link_type'] === '') {
                        continue;
                    }
                    $line['savings_account'] = $src['savings_account'];
                    $line['link_type'] = $src['link_type'];
                    $line['member_pid'] = $src['member_pid'];
                    $line['member_id'] = $src['member_id'];
                    $used[$i] = true;
                    break;
                }
            }
            $out[] = $line;
        }
        return $out;
    }
}

if (!function_exists('cd_sl_account_codes')) {
    function cd_sl_account_codes($list) {
        $out = array();
        if (!is_array($list)) {
            return $out;
        }
        foreach ($list as $item) {
            if (is_array($item) && isset($item['account'])) {
                $code = trim((string) $item['account']);
            } elseif (is_object($item) && isset($item->account)) {
                $code = trim((string) $item->account);
            } else {
                $code = trim((string) $item);
            }
            if ($code !== '' && !in_array($code, $out, true)) {
                $out[] = $code;
            }
        }
        return $out;
    }
}

if (!function_exists('cd_sl_msg_savings_create')) {
    function cd_sl_msg_savings_create($name, $account) {
        return 'Create a savings account for ' . $name . ' on GL ' . $account
            . ' before posting. This member has no active savings account for that chart account,'
            . ' so the General Ledger was not posted and the savings subsidiary ledger was not updated.';
    }
}

if (!function_exists('cd_sl_msg_savings_link')) {
    function cd_sl_msg_savings_link($name, $account) {
        return 'Link the savings account for ' . $name . ' on GL ' . $account
            . ' before posting. The member has an active savings account, but this Cash Disbursement line does not link it,'
            . ' so the General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_savings_mismatch')) {
    function cd_sl_msg_savings_mismatch($savings_account, $account, $name) {
        return 'The savings account ' . $savings_account . ' linked on GL ' . $account
            . ' is not an active savings account of ' . $name . '. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_savings_need_member')) {
    function cd_sl_msg_savings_need_member($account) {
        return 'GL ' . $account . ' is a member savings account. Choose Paid To: Member or Loan Release'
            . ' and link the member\'s savings account before posting. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_cbu_create')) {
    function cd_sl_msg_cbu_create($name, $account) {
        return 'Create a Capital Build Up (CBU) account for ' . $name . ' before posting GL ' . $account
            . '. The General Ledger was not posted and the CBU subsidiary ledger was not updated.';
    }
}

if (!function_exists('cd_sl_msg_cbu_need_member')) {
    function cd_sl_msg_cbu_need_member($account) {
        return 'GL ' . $account . ' is Capital Build Up (CBU). Link this Cash Disbursement to the member'
            . ' before posting so the CBU subsidiary ledger stays in sync. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_share_need_member')) {
    function cd_sl_msg_share_need_member($account) {
        return 'GL ' . $account . ' is Paid-up Capital / Share Capital. Link this Cash Disbursement to the member'
            . ' before posting so the share subsidiary ledger stays in sync. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_share_setup')) {
    function cd_sl_msg_share_setup($account) {
        return 'Configure share settings (cost per share) before posting Paid-up Capital on GL ' . $account
            . '. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_share_missing')) {
    function cd_sl_msg_share_missing($name, $account) {
        return 'Record paid-up shares for ' . $name . ' before posting a share refund on GL ' . $account
            . '. This member has no share balance, so the General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_share_short')) {
    function cd_sl_msg_share_short($name, $account) {
        return 'Paid-up share balance for ' . $name . ' is less than the refund on GL ' . $account
            . '. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_msg_loan_block')) {
    function cd_sl_msg_loan_block($account) {
        return 'GL ' . $account . ' is a loan receivable. Post it on a Loan Release cash disbursement'
            . ' so the loan subsidiary ledger is updated. The General Ledger was not posted.';
    }
}

if (!function_exists('cd_sl_member_label')) {
    function cd_sl_member_label($context) {
        $name = isset($context['member_name']) ? trim((string) $context['member_name']) : '';
        return $name !== '' ? $name : 'this member';
    }
}

if (!function_exists('cd_sl_share_split')) {
    /**
     * Same whole-share split the share refund screen uses (intval and %).
     *
     * @return array share_number, remainder
     */
    function cd_sl_share_split($amount, $cost_per_share) {
        $cost = (float) $cost_per_share;
        if ($cost <= 0) {
            return array(0, 0);
        }
        $quotient = intval($amount / $cost);
        $remainder = $amount % $cost;
        return array($quotient, $remainder);
    }
}

if (!function_exists('cd_sl_posting_decision')) {
    /**
     * Decide whether a cash disbursement journal may post.
     *
     * action skip: already on the general ledger; do not post again.
     * action block: do not insert GL and do not touch a subsidiary ledger.
     * action post: GL lines plus the subsidiary-ledger operations that must
     * run in the same transaction. loan_sl = release_finalize means the loan
     * schedule / offset settlement (not a second member-savings post) runs
     * with loan-release finalization.
     *
     * A reversing voucher (is_reversal) still posts GL. Subsidiary lines that
     * were never linked are left alone, because they never updated a sub-ledger.
     * Linked lines are reversed with the GL.
     *
     * @param bool $already_posted
     * @param array $lines
     * @param array $catalog
     * @param array $context
     * @return array
     */
    function cd_sl_posting_decision($already_posted, $lines, $catalog, $context) {
        if (!is_array($context)) {
            $context = array();
        }
        $member = array(
            'pid' => isset($context['member_pid']) ? $context['member_pid'] : '',
            'member_id' => isset($context['member_id']) ? $context['member_id'] : '',
        );
        $prepared = cd_sl_prepare_lines($lines, $catalog, $member);
        $empty = array(
            'action' => 'post',
            'ok' => true,
            'errors' => array(),
            'gl' => array(),
            'sl' => array(),
            'lines' => $prepared,
            'loan_sl' => '',
        );
        if ($already_posted) {
            $empty['action'] = 'skip';
            return $empty;
        }
        if (!empty($context['cancelled'])) {
            return $empty;
        }

        $name = cd_sl_member_label($context);
        $member_linked = !empty($context['member_linked']) && trim((string) $member['pid']) !== '';
        $is_loan_release = !empty($context['is_loan_release']);
        $is_reversal = !empty($context['is_reversal']);
        $savings_by_coa = isset($context['savings_by_coa']) && is_array($context['savings_by_coa'])
            ? $context['savings_by_coa'] : array();
        $cbu_open = !empty($context['cbu_open']);
        $share_configured = !empty($context['share_configured']);
        $share_balance = isset($context['share_balance']) ? (float) $context['share_balance'] : 0;

        $errors = array();
        $gl = array();
        $sl = array();
        $loan_sl = '';

        foreach ($prepared as $line) {
            if ($line['account'] === '' || !cd_sl_line_has_amount($line)) {
                continue;
            }
            $gl[] = $line;
            $kind = cd_sl_kind($line['account'], $catalog);
            if ($kind === '') {
                continue;
            }
            list($direction, $amount) = cd_sl_line_direction($line);

            if ($kind === 'loan') {
                if ($is_loan_release || $is_reversal) {
                    $loan_sl = 'release_finalize';
                    continue;
                }
                $errors[] = cd_sl_msg_loan_block($line['account']);
                continue;
            }

            if ($kind === 'savings') {
                $matches = array();
                if (isset($savings_by_coa[$line['account']])) {
                    $matches = cd_sl_account_codes($savings_by_coa[$line['account']]);
                }
                if ($line['savings_account'] === '') {
                    if ($is_reversal) {
                        continue;
                    }
                    if (!$member_linked) {
                        $errors[] = cd_sl_msg_savings_need_member($line['account']);
                    } elseif (empty($matches)) {
                        $errors[] = cd_sl_msg_savings_create($name, $line['account']);
                    } else {
                        $errors[] = cd_sl_msg_savings_link($name, $line['account']);
                    }
                    continue;
                }
                if (!$is_reversal && $member_linked && !in_array($line['savings_account'], $matches, true)) {
                    $errors[] = cd_sl_msg_savings_mismatch($line['savings_account'], $line['account'], $name);
                    continue;
                }
                $sl[] = array(
                    'kind' => 'savings',
                    'gl_account' => $line['account'],
                    'savings_account' => $line['savings_account'],
                    'direction' => $direction,
                    'amount' => $amount,
                    'member_pid' => $line['member_pid'],
                    'member_id' => $line['member_id'],
                );
                continue;
            }

            if ($kind === 'cbu') {
                if (!$member_linked || $line['link_type'] !== 'cbu' || $line['member_pid'] === '') {
                    if ($is_reversal) {
                        continue;
                    }
                    $errors[] = cd_sl_msg_cbu_need_member($line['account']);
                    continue;
                }
                if (!$is_reversal && !$cbu_open) {
                    $errors[] = cd_sl_msg_cbu_create($name, $line['account']);
                    continue;
                }
                $sl[] = array(
                    'kind' => 'cbu',
                    'gl_account' => $line['account'],
                    'savings_account' => '',
                    'direction' => $direction,
                    'amount' => $amount,
                    'member_pid' => $line['member_pid'],
                    'member_id' => $line['member_id'],
                );
                continue;
            }

            if ($kind === 'share') {
                if (!$member_linked || $line['link_type'] !== 'share' || $line['member_pid'] === '') {
                    if ($is_reversal) {
                        continue;
                    }
                    $errors[] = cd_sl_msg_share_need_member($line['account']);
                    continue;
                }
                if (!$is_reversal && !$share_configured) {
                    $errors[] = cd_sl_msg_share_setup($line['account']);
                    continue;
                }
                if ($direction === 'debit' && !$is_reversal) {
                    if ($share_balance <= 0.009) {
                        $errors[] = cd_sl_msg_share_missing($name, $line['account']);
                        continue;
                    }
                    if ($share_balance + 0.009 < $amount) {
                        $errors[] = cd_sl_msg_share_short($name, $line['account']);
                        continue;
                    }
                }
                $sl[] = array(
                    'kind' => 'share',
                    'gl_account' => $line['account'],
                    'savings_account' => '',
                    'direction' => $direction,
                    'amount' => $amount,
                    'member_pid' => $line['member_pid'],
                    'member_id' => $line['member_id'],
                );
            }
        }

        if (!empty($errors)) {
            return array(
                'action' => 'block',
                'ok' => false,
                'errors' => $errors,
                'gl' => array(),
                'sl' => array(),
                'lines' => $prepared,
                'loan_sl' => '',
            );
        }

        return array(
            'action' => 'post',
            'ok' => true,
            'errors' => array(),
            'gl' => $gl,
            'sl' => $sl,
            'lines' => $prepared,
            'loan_sl' => $loan_sl,
        );
    }
}
