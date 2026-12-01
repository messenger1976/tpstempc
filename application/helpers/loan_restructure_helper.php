<?php

/**
 * Loan restructuring journal.
 *
 * Pure function: no database and no chart-of-accounts codes. Callers pass the
 * new contract amount, the payment-method cash account, the new product's
 * receivable, and each old loan's assessed components and product accounts.
 *
 * Cash is the plug: payoff (net of waivers) + deductions − new principal.
 *   cash in, or exactly zero  → Official Receipt (cash_receipt)
 *   cash out                   → Cash Disbursement (cash_disbursement)
 *
 * Interest and penalty are credited once, at the assessed amount. A waiver is
 * a contra debit and reduces the cash plug. It is not a second income credit.
 */

if (!function_exists('build_restructure_journal')) {

    /**
     * @param float  $new_principal
     * @param string $cash_account            payment-method chart account; required only when cash moves
     * @param string $new_receivable_account  new product loan_principle_account
     * @param array  $old_loans               each: LID, principal, interest, penalty, other,
     *                                        penalty_waived, interest_waived,
     *                                        principle_account, interest_account, penalty_account,
     *                                        penalty_waived_account, interest_waived_account
     * @param array  $deductions              each: account, amount, description
     * @return array
     */
    function build_restructure_journal($new_principal, $cash_account, $new_receivable_account, $old_loans, $deductions = array()) {
        $new_principal = round((float) $new_principal, 2);
        $cash_account = trim((string) $cash_account);
        $new_receivable_account = trim((string) $new_receivable_account);
        if (!is_array($old_loans)) {
            $old_loans = array();
        }
        if (!is_array($deductions)) {
            $deductions = array();
        }

        $fail = function ($message) {
            return array(
                'success' => false,
                'message' => $message,
                'document' => '',
                'lines' => array(),
                'cash_in' => 0.0,
                'cash_out' => 0.0,
                'payoff' => 0.0,
                'total_debit' => 0.0,
                'total_credit' => 0.0,
            );
        };

        if ($new_principal < -0.009) {
            return $fail('New principal cannot be negative.');
        }
        if ($new_principal > 0.009 && $new_receivable_account === '') {
            return $fail('The new loan product has no principal receivable account.');
        }

        $lines = array();
        $payoff = 0.0;

        if ($new_principal > 0.009) {
            $lines[] = array(
                'account' => $new_receivable_account,
                'debit' => $new_principal,
                'credit' => 0.0,
                'description' => 'Loan principal',
            );
        }

        $deduction_total = 0.0;
        foreach ($deductions as $deduction) {
            $amount = isset($deduction['amount']) ? round((float) $deduction['amount'], 2) : 0.0;
            $account = isset($deduction['account']) ? trim((string) $deduction['account']) : '';
            if ($amount <= 0.009) {
                continue;
            }
            if ($account === '') {
                return $fail('A proceeds deduction has an amount but no account.');
            }
            $deduction_total = round($deduction_total + $amount, 2);
            $lines[] = array(
                'account' => $account,
                'debit' => 0.0,
                'credit' => $amount,
                'description' => isset($deduction['description']) && $deduction['description'] !== ''
                    ? (string) $deduction['description'] : 'Deduction',
            );
        }

        foreach ($old_loans as $old) {
            if (!is_array($old)) {
                continue;
            }
            $lid = isset($old['LID']) ? trim((string) $old['LID']) : '';
            $principal = isset($old['principal']) ? round((float) $old['principal'], 2) : 0.0;
            $interest = isset($old['interest']) ? round((float) $old['interest'], 2) : 0.0;
            $penalty = isset($old['penalty']) ? round((float) $old['penalty'], 2) : 0.0;
            $other = isset($old['other']) ? round((float) $old['other'], 2) : 0.0;
            $waive_penalty = isset($old['penalty_waived']) ? round((float) $old['penalty_waived'], 2) : 0.0;
            $waive_interest = isset($old['interest_waived']) ? round((float) $old['interest_waived'], 2) : 0.0;
            if ($waive_penalty < 0) {
                $waive_penalty = 0.0;
            }
            if ($waive_interest < 0) {
                $waive_interest = 0.0;
            }
            if ($waive_penalty - $penalty > 0.009 || $waive_interest - $interest > 0.009) {
                return $fail('A waiver on loan ' . $lid . ' is larger than the amount assessed.');
            }
            $waive_penalty = round(min($waive_penalty, $penalty), 2);
            $waive_interest = round(min($waive_interest, $interest), 2);

            $principle_account = isset($old['principle_account']) ? trim((string) $old['principle_account']) : '';
            $interest_account = isset($old['interest_account']) ? trim((string) $old['interest_account']) : '';
            $penalty_account = isset($old['penalty_account']) ? trim((string) $old['penalty_account']) : '';
            $penalty_waived_account = isset($old['penalty_waived_account']) ? trim((string) $old['penalty_waived_account']) : '';
            $interest_waived_account = isset($old['interest_waived_account']) ? trim((string) $old['interest_waived_account']) : '';

            $credits = array(
                array($principal, $principle_account, 'Offset principal ' . $lid, 'principal'),
                array($interest, $interest_account, 'Offset interest ' . $lid, 'interest'),
                array($penalty, $penalty_account, 'Offset penalty ' . $lid, 'penalty'),
                array($other, $principle_account, 'Offset other ' . $lid, 'other'),
            );
            foreach ($credits as $credit) {
                if ($credit[0] <= 0.009) {
                    continue;
                }
                if ($credit[1] === '') {
                    return $fail('Loan ' . $lid . ' has ' . $credit[3] . ' but the product has no account for it.');
                }
                $lines[] = array(
                    'account' => $credit[1],
                    'debit' => 0.0,
                    'credit' => $credit[0],
                    'description' => $credit[2],
                );
            }
            if ($waive_penalty > 0.009) {
                if ($penalty_waived_account === '') {
                    return $fail('Loan ' . $lid . ' waives penalty but the product has no penalty-waived account.');
                }
                $lines[] = array(
                    'account' => $penalty_waived_account,
                    'debit' => $waive_penalty,
                    'credit' => 0.0,
                    'description' => 'Penalty waived ' . $lid,
                );
            }
            if ($waive_interest > 0.009) {
                if ($interest_waived_account === '') {
                    return $fail('Loan ' . $lid . ' waives interest but the product has no interest-waived account.');
                }
                $lines[] = array(
                    'account' => $interest_waived_account,
                    'debit' => $waive_interest,
                    'credit' => 0.0,
                    'description' => 'Interest waived ' . $lid,
                );
            }

            $payoff = round($payoff + $principal + $interest + $penalty + $other - $waive_penalty - $waive_interest, 2);
        }

        // Positive net: new loan is larger than the payoff, member is paid (cash out).
        // Negative net: member pays in. Zero: no cash line, still an Official Receipt
        // when an old loan is being settled.
        $net = round($new_principal - $payoff - $deduction_total, 2);
        $cash_in = 0.0;
        $cash_out = 0.0;
        $has_old = false;
        foreach ($old_loans as $old) {
            if (is_array($old)) {
                $has_old = true;
                break;
            }
        }

        if ($net > 0.009) {
            $cash_out = $net;
            if ($cash_account === '') {
                return $fail('The payment method has no chart account for the cash paid to the member.');
            }
            $lines[] = array(
                'account' => $cash_account,
                'debit' => 0.0,
                'credit' => $cash_out,
                'description' => 'Net cash to member',
            );
            $document = 'cash_disbursement';
        } elseif ($net < -0.009) {
            $cash_in = round(-$net, 2);
            if ($cash_account === '') {
                return $fail('The payment method has no chart account for the cash collected from the member.');
            }
            $lines[] = array(
                'account' => $cash_account,
                'debit' => $cash_in,
                'credit' => 0.0,
                'description' => 'Cash from member',
            );
            $document = 'cash_receipt';
        } else {
            $document = $has_old ? 'cash_receipt' : 'cash_disbursement';
        }

        $total_debit = 0.0;
        $total_credit = 0.0;
        foreach ($lines as $line) {
            $total_debit = round($total_debit + (float) $line['debit'], 2);
            $total_credit = round($total_credit + (float) $line['credit'], 2);
        }
        if (abs($total_debit - $total_credit) > 0.01) {
            return $fail('Restructuring journal does not balance.');
        }
        if (empty($lines)) {
            return $fail('Restructuring journal has no lines.');
        }

        return array(
            'success' => true,
            'message' => '',
            'document' => $document,
            'lines' => $lines,
            'cash_in' => $cash_in,
            'cash_out' => $cash_out,
            'payoff' => $payoff,
            'total_debit' => $total_debit,
            'total_credit' => $total_credit,
        );
    }
}

if (!function_exists('restructure_document_from_lines')) {

    /**
     * Classify a saved worksheet from the descriptions build_restructure_journal() writes.
     * A "Net cash to member" credit is cash out. Offset lines or "Cash from member" are an OR.
     * A plain release (no offset) stays a Cash Disbursement.
     *
     * @param array $lines
     * @return string cash_receipt|cash_disbursement
     */
    function restructure_document_from_lines($lines) {
        if (!is_array($lines)) {
            return 'cash_disbursement';
        }
        $has_offset = false;
        foreach ($lines as $line) {
            $description = '';
            $credit = 0.0;
            $debit = 0.0;
            if (is_array($line)) {
                $description = isset($line['description']) ? (string) $line['description'] : '';
                $credit = isset($line['credit']) ? (float) $line['credit'] : 0.0;
                $debit = isset($line['debit']) ? (float) $line['debit'] : 0.0;
            } elseif (is_object($line)) {
                $description = isset($line->description) ? (string) $line->description : '';
                $credit = isset($line->credit) ? (float) $line->credit : 0.0;
                $debit = isset($line->debit) ? (float) $line->debit : 0.0;
            }
            if ($description === 'Net cash to member' && $credit > 0.009) {
                return 'cash_disbursement';
            }
            if ($description === 'Cash from member' && $debit > 0.009) {
                $has_offset = true;
            }
            if (strpos($description, 'Offset ') === 0) {
                $has_offset = true;
            }
        }
        return $has_offset ? 'cash_receipt' : 'cash_disbursement';
    }
}

if (!function_exists('restructure_cash_in_from_lines')) {

    /**
     * Cash collected on the worksheet (debit described "Cash from member").
     * Zero when the new principal equals the payoff.
     *
     * @param array $lines
     * @return float
     */
    function restructure_cash_in_from_lines($lines) {
        $cash = 0.0;
        if (!is_array($lines)) {
            return 0.0;
        }
        foreach ($lines as $line) {
            $description = '';
            $debit = 0.0;
            if (is_array($line)) {
                $description = isset($line['description']) ? (string) $line['description'] : '';
                $debit = isset($line['debit']) ? (float) $line['debit'] : 0.0;
            } elseif (is_object($line)) {
                $description = isset($line->description) ? (string) $line->description : '';
                $debit = isset($line->debit) ? (float) $line->debit : 0.0;
            }
            if ($description === 'Cash from member') {
                $cash = round($cash + $debit, 2);
            }
        }
        return $cash;
    }
}
