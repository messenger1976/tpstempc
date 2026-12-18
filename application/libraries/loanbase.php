<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of loan
 *
 * @author Helma Technologies Co Ltd
 */
class Loanbase {

    const BONUS_LOAN_PRODUCT_ID = 14;

    /**
     * Only the Bonus Loan product accepts decimal installment terms (e.g. 0.07).
     */
    function allows_decimal_term($product_type = null, $product_name = null) {
        if ($product_type !== null && (int) $product_type === self::BONUS_LOAN_PRODUCT_ID) {
            return true;
        }
        if ($product_name !== null && strcasecmp(trim((string) $product_name), 'Bonus Loan') === 0) {
            return true;
        }
        return false;
    }

    /**
     * Every Bonus Loan (decimal or whole-number term) has its interest deducted
     * at release and is repaid in a single principal payment on the next bonus
     * date (May 15 or Nov 15). The term is stored as entered but no longer
     * drives the installment or the contract interest.
     */
    function is_single_payment_bonus($term, $product_type = null, $product_name = null) {
        return (float) $term > 0 && $this->allows_decimal_term($product_type, $product_name);
    }

    /**
     * Earlier name, kept for callers written when only fractional terms
     * (0 < term < 1) were single-payment. Now true for every Bonus Loan.
     */
    function is_fractional_bonus_term($term, $product_type = null, $product_name = null) {
        return $this->is_single_payment_bonus($term, $product_type, $product_name);
    }

    /**
     * Interest deducted when a Bonus Loan is released:
     * principal x monthly rate (rate / 12 / 100) x term, rounded to 2 decimals.
     * e.g. 18,000 x 2% x 5.87 = 2,113.20. Informational only: the interest line
     * on the release worksheet / Cash Disbursement is entered by the user.
     */
    function bonus_release_interest($principal, $term, $rate = 24) {
        return round((float) $principal * (((float) $rate / 12) / 100) * (float) $term, 2);
    }

    /**
     * First installment due date from a reference (release/application) date.
     * Bonus Loans fall due on the next bonus date: May 15 of the same year if
     * on/before May 15, Nov 15 of the same year if after May 15 and on/before
     * Nov 15, otherwise May 15 of the next year. All other loans fall due one
     * period later.
     */
    function first_due_date($reference_date, $interval = 1, $term = 1, $product_type = null, $product_name = null) {
        $ts = strtotime((string) $reference_date);
        if ($ts === false) {
            return '';
        }
        $ref_ymd = date('Y-m-d', $ts);
        if ($this->is_single_payment_bonus($term, $product_type, $product_name)) {
            $year = (int) date('Y', $ts);
            $md = date('m-d', $ts);
            if ($md <= '05-15') {
                return sprintf('%04d-05-15', $year);
            }
            if ($md <= '11-15') {
                return sprintf('%04d-11-15', $year);
            }
            return sprintf('%04d-05-15', $year + 1);
        }
        return date('Y-m-d', strtotime($ref_ymd . (((int) $interval === 2) ? ' +7 days' : ' +1 month')));
    }

    function get_installment($rate, $pricipal, $installment, $interest_method = 1, $interval = 1, $product_type = null, $product_name = null) {
        if ($this->is_single_payment_bonus($installment, $product_type, $product_name)) {
            return round((float) $pricipal, 2);
        }

        $amount = 0;
        $rate_required = 0;
        if ($interval == 1) {
            //monthly
            $rate_required = (($rate / 12) / 100);
        }else if($interval == 2){
            //weekly
          $rate_required = (($rate / 52) / 100);   
        }

        if ($interest_method == 1) {
            $up = pow((1 + $rate_required), $installment);

            $down = (pow((1 + $rate_required), $installment) - 1);

            $amount = (($pricipal * ($up / $down)) * $rate_required);
        } else if ($interest_method == 2) {
            $interest_per_month = $rate_required * $pricipal;
            $amount = ($pricipal / $installment) + $interest_per_month;
        }

        return round($amount, 2);
    }

    //

    function totalInterest($rate, $initialprinciple, $installment, $repay_amount, $interest_method = 1, $interval = 1, $product_type = null, $product_name = null) {
        if ($this->is_single_payment_bonus($installment, $product_type, $product_name)) {
            return 0.0;
        }
        $rate_required = 0;
        if ($interval == 1) {
            //monthly
            $rate_required = (($rate / 12) / 100);
        }else if($interval == 2){
            //weekly
          $rate_required = (($rate / 52) / 100);   
        }
        
        $interest = 0;
        if ($interest_method == 1) {
            $principal_init = $initialprinciple;

            for ($i = 1; $i <= $installment; $i++) {
                $tmp_int = ($rate_required * $initialprinciple);
                $interest += ($rate_required * $initialprinciple);
                $initialprinciple = ($initialprinciple - ($repay_amount - $tmp_int));
            }
        } else if ($interest_method == 2) {
            $interest_per_month = $rate_required * $initialprinciple;
            $interest = $interest_per_month * $installment;
        }

        return round($interest, 2);
    }

    function create_repayment_schedule($repayamount, $rate, $installment, $startdate, $initialprinciple, $LID, $interest_method = 1, $interval = 1, $product_type = null, $product_name = null) {
        $rate_required = 0;
        $schedule = array();
        if ($this->is_single_payment_bonus($installment, $product_type, $product_name)) {
            // One payment of the full principal, no interest (deducted at release).
            // The principal is used rather than the stored installment so a Bonus
            // Loan saved before this rule (monthly installment incl. interest)
            // still gets a single principal row when its schedule is built.
            $principal_init = round((float) $initialprinciple, 2);
            $schedule[] = array(
                'repaydate' => $startdate,
                'month' => date('Ym', strtotime($startdate)),
                'LID' => $LID,
                'PIN' => (function_exists('current_user') && current_user()) ? current_user()->PIN : '',
                'installment_number' => 1,
                'repayamount' => $principal_init,
                'interest' => 0.00,
                'principle' => $principal_init,
                'balance' => 0,
            );
            return $schedule;
        }
        $increase_day = '';
        if ($interval == 1) {
            $rate_required = (($rate / 12) / 100);
            $increase_day = '+1 month';
        }else if($interval == 2){
            //weekly
          $rate_required = (($rate / 52) / 100); 
          $increase_day = "+7 days";
        }

        if ($interest_method == 1) {
            $date = $startdate;
            $principal_init = $initialprinciple;
            $llop = $repayamount;
            for ($i = 1; $i <= $installment; $i++) {
                $repayamount = $llop;
                $array = array();
                //$tmp_int = ($rate_required * $initialprinciple);
                $array['repaydate'] = $date;
                $array['month'] = date('Ym',  strtotime($date));
                $array['LID'] = $LID;
                 $array['PIN'] = current_user()->PIN;
                $array['installment_number'] = $i;
                $array['repayamount'] = $repayamount;
                $interest = $rate_required * $initialprinciple;
                $array['interest'] = round($interest, 2);
                $array['principle'] = round(($repayamount - $interest), 2);
                $balance = ($initialprinciple - $array['principle']);
                // Clamp the running principal, not just the stored balance: a negative
                // running figure bills interest on a negative principal and makes every
                // later row negative. schedule_overrun() is what refuses such a contract.
                $array['balance'] = ($balance > 0 ? round($balance, 2) : 0);
                $schedule[] = $array;
                $initialprinciple = $array['balance'];
                $date1 = date("Y-m-d", strtotime(date("Y-m-d", strtotime($date)) .$increase_day));
                $date = $date1;
            }
        } else if ($interest_method == 2) {
            $date = $startdate;
            $principal_init = $initialprinciple;
            $llop = $repayamount;
            $interest = $rate_required * $initialprinciple;
            for ($i = 1; $i <= $installment; $i++) {
                $repayamount = $llop;
                $array = array();
                //$tmp_int = ($rate_required * $initialprinciple);
                $array['repaydate'] = $date;
                $array['month'] = date('Ym',  strtotime($date));
                $array['LID'] = $LID;
                $array['PIN'] = current_user()->PIN;
                $array['installment_number'] = $i;
                $array['repayamount'] = $repayamount;
                $array['interest'] = round($interest, 2);
                $array['principle'] = round(($repayamount - $interest), 2);
                $balance = ($initialprinciple - $array['principle']);
                // Same clamp as the declining-balance block above.
                $array['balance'] = ($balance > 0 ? round($balance, 2) : 0);
                $schedule[] = $array;
                $initialprinciple = $array['balance'];
                $date1 = date("Y-m-d", strtotime(date("Y-m-d", strtotime($date)) . $increase_day));
                $date = $date1;
            }
        }
        return $schedule;
    }

    /**
     * Does a generated schedule actually amortise the principal it was built from?
     *
     * create_repayment_schedule() spreads the contract's own installment_amount over
     * the contract's own basic_amount / number_istallment / rate. When those figures
     * disagree (a contract edited after the fact, a reloan, an imported schedule), the
     * term either repays the whole principal long before it ends - which is what used
     * to leave a negative running balance and negative interest on every later row -
     * or never repays it at all. Those rows are what the Amount Due panels show as
     * Principal / Interest and what the repayment planner posts to the GL, so such a
     * contract must be corrected rather than stored.
     *
     * Read-only. Call it before writing a schedule.
     *
     * @param array $schedule         rows from create_repayment_schedule()
     * @param float $initialprinciple loan_contract.basic_amount
     * @return array{ok:bool,total_principle:float,overrun:float,shortfall:float,negative_rows:int}
     */
    function schedule_overrun(array $schedule, $initialprinciple) {
        $principal = round((float) $initialprinciple, 2);
        $total_principle = 0.0;
        $negative_rows = 0;
        foreach ($schedule as $row) {
            $total_principle += isset($row['principle']) ? (float) $row['principle'] : 0.0;
            if (isset($row['interest']) && (float) $row['interest'] < 0) {
                $negative_rows++;
            }
        }
        $total_principle = round($total_principle, 2);
        // Rounding across the term moves this by cents; half a percent (or a peso, for a
        // small loan) is the boundary between rounding and terms that disagree.
        $tolerance = round(max(1.00, abs($principal) * 0.005), 2);
        $delta = round($total_principle - $principal, 2);
        return array(
            'ok' => ($negative_rows === 0 && abs($delta) <= $tolerance),
            'total_principle' => $total_principle,
            'overrun' => round(max(0, $delta), 2),
            'shortfall' => round(max(0, -$delta), 2),
            'negative_rows' => (int) $negative_rows,
        );
    }

    function rowd($repay, $rate, $installment, $interval = 1) {
        $rate_required = 0;
        //$increate_day//
        if ($interval == 1) {
            $rate_required = (($rate / 12) / 100);
        }
        $up = pow((1 + $rate_required), $installment);

        $down = (pow((1 + $rate_required), $installment) - 1);

        $tmp = (($up / $down) * $rate_required);

        return ($repay / $tmp);
    }

    /**
     * Interest method the Cash Disbursement release uses when it builds a
     * schedule. An unknown method is treated as declining balance, the same
     * fallback as loan_model::_finalize_linked_loan_release. The interval is
     * passed through; only 1 (monthly) and 2 (weekly) can be quoted.
     *
     * @return array{interest_method:int,interval:int}
     */
    function gl_schedule_params($interest_method, $interval) {
        $method = ((int) $interest_method === 1 || (int) $interest_method === 2) ? (int) $interest_method : 1;
        return array('interest_method' => $method, 'interval' => (int) $interval);
    }

    /**
     * Installment, interest and total that create_repayment_schedule() will
     * actually amortise for these terms.
     *
     * The figures are derived from principal, term, rate, method and interval.
     * A caller-supplied installment is not an input: that is what left edited
     * contracts with a stale installment_amount that later failed the
     * disbursement schedule_overrun() check.
     *
     * @return array{ok:bool,reason:string,principal:float,installment_amount:float,total_interest_amount:float,total_loan:float,overrun:array}
     */
    function quote_contract($rate, $principal, $installment, $interest_method = 1, $interval = 1, $LID = 'QUOTE', $product_type = null, $product_name = null) {
        $principal = round((float) $principal, 2);
        $rate = (float) $rate;
        $term = $installment;
        $term_f = (float) $term;
        $allows_decimal = $this->allows_decimal_term($product_type, $product_name);
        $has_fraction = abs($term_f - round($term_f)) > 0.0001;
        $empty = array(
            'ok' => false,
            'reason' => 'incomplete',
            'principal' => $principal,
            'installment_amount' => 0.0,
            'total_interest_amount' => 0.0,
            'total_loan' => $principal,
            'overrun' => array(),
        );
        if ($principal <= 0 || $term_f <= 0) {
            return $empty;
        }
        if (!$allows_decimal && ($term_f < 1 || $has_fraction)) {
            $empty['reason'] = $has_fraction ? 'decimal_not_allowed' : 'incomplete';
            return $empty;
        }

        $rules = $this->gl_schedule_params($interest_method, $interval);
        $method = $rules['interest_method'];
        $every = $rules['interval'];
        if ($every !== 1 && $every !== 2) {
            $empty['reason'] = 'no_interval';
            return $empty;
        }

        $periodic = ($every === 1) ? (($rate / 12) / 100) : (($rate / 52) / 100);
        if ($method === 1 && $periodic <= 0) {
            $empty['reason'] = 'zero_rate';
            return $empty;
        }

        $installment_amount = $this->get_installment($rate, $principal, $term, $method, $every, $product_type, $product_name);
        if (!is_finite($installment_amount) || $installment_amount <= 0) {
            $empty['reason'] = 'incomplete';
            return $empty;
        }
        $interest = $this->totalInterest($rate, $principal, $term, $installment_amount, $method, $every, $product_type, $product_name);
        if (!is_finite($interest)) {
            $empty['reason'] = 'incomplete';
            $empty['installment_amount'] = $installment_amount;
            return $empty;
        }

        $schedule = $this->create_repayment_schedule(
            $installment_amount, $rate, $term, date('Y-m-d'), $principal, $LID, $method, $every, $product_type, $product_name
        );
        if (!is_array($schedule) || count($schedule) < 1) {
            $empty['reason'] = 'incomplete';
            $empty['installment_amount'] = $installment_amount;
            $empty['total_interest_amount'] = round((float) $interest, 2);
            return $empty;
        }
        $overrun = $this->schedule_overrun($schedule, $principal);
        $total_loan = round($principal + (float) $interest, 2);
        if (empty($overrun['ok'])) {
            $empty['reason'] = 'overrun';
            $empty['installment_amount'] = $installment_amount;
            $empty['total_interest_amount'] = round((float) $interest, 2);
            $empty['total_loan'] = $total_loan;
            $empty['overrun'] = $overrun;
            return $empty;
        }

        return array(
            'ok' => true,
            'reason' => '',
            'principal' => $principal,
            'installment_amount' => $installment_amount,
            'total_interest_amount' => round((float) $interest, 2),
            'total_loan' => $total_loan,
            'overrun' => $overrun,
        );
    }

    /**
     * Would the installment already stored on the contract survive the same
     * schedule_overrun() guard Cash Disbursement uses at posting time?
     */
    function stored_contract_amortises($installment_amount, $rate, $term, $principal, $interest_method, $interval, $LID = 'CHK', $product_type = null, $product_name = null) {
        $term_f = (float) $term;
        $allows_decimal = $this->allows_decimal_term($product_type, $product_name);
        $has_fraction = abs($term_f - round($term_f)) > 0.0001;
        if ((float) $principal <= 0 || $term_f <= 0 || (float) $installment_amount <= 0) {
            return false;
        }
        if (!$allows_decimal && ($term_f < 1 || $has_fraction)) {
            return false;
        }
        // A Bonus Loan contract must carry the principal-only installment. Older
        // whole-number Bonus Loans still hold a monthly installment that includes
        // interest; their single-payment schedule row is the principal, so check
        // the stored installment itself or Loan Edit would stay hidden.
        if ($this->is_single_payment_bonus($term, $product_type, $product_name)
                && abs(round((float) $installment_amount, 2) - round((float) $principal, 2)) > 0.009) {
            return false;
        }
        $rules = $this->gl_schedule_params($interest_method, $interval);
        if ($rules['interval'] !== 1 && $rules['interval'] !== 2) {
            return false;
        }
        $schedule = $this->create_repayment_schedule(
            $installment_amount,
            $rate,
            $term,
            date('Y-m-d'),
            $principal,
            $LID,
            $rules['interest_method'],
            $rules['interval'],
            $product_type,
            $product_name
        );
        if (!is_array($schedule) || count($schedule) < 1) {
            return false;
        }
        $overrun = $this->schedule_overrun($schedule, $principal);
        return !empty($overrun['ok']);
    }

    /**
     * An undisbursed loan with no schedule can still be corrected. Once it has
     * been disbursed, or a schedule has been stored, the contract figures stay
     * as they are. A loan locked after evaluation (edit = 1) stays locked while
     * its stored installment still amortises, and can be saved again when it
     * does not — that is the case that fails later at Cash Disbursement.
     */
    function terms_can_be_edited($disburse, $edit_flag, $schedule_rows, $stored_amortises) {
        if ((int) $disburse === 1) {
            return false;
        }
        if ((int) $schedule_rows > 0) {
            return false;
        }
        if ((int) $edit_flag === 0) {
            return true;
        }
        return !$stored_amortises;
    }

    /**
     * Whether a loan-list row should show the Edit button.
     *
     * Same rule as terms_can_be_edited(): an application still being prepared
     * (edit = 0) can be opened, and so can an undisbursed loan with no schedule
     * whose stored installment does not amortise. Disbursed loans, loans that
     * already have a schedule, and evaluated loans whose installment amortises
     * stay hidden.
     */
    function loan_list_shows_edit($disburse, $edit_flag, $schedule_rows, $installment_amount, $rate, $term, $principal, $interest_method, $interval, $product_type = null, $product_name = null) {
        $amortises = true;
        if ((int) $disburse !== 1 && (int) $schedule_rows <= 0 && (int) $edit_flag !== 0) {
            $amortises = $this->stored_contract_amortises(
                $installment_amount, $rate, $term, $principal, $interest_method, $interval, 'CHK', $product_type, $product_name
            );
        }
        return $this->terms_can_be_edited($disburse, $edit_flag, $schedule_rows, $amortises);
    }

    /**
     * Amounts to write when an edited loan is saved.
     *
     * $stored describes the contract as it is now (used only to decide whether
     * the loan may be changed). $proposed is the product, principal and term
     * from the form. The returned installment is always the recalculated one.
     *
     * @param array $stored   LID, disburse, edit, installment_amount, rate, term, principal, interest_method, interval
     * @param int   $schedule_rows
     * @param array $proposed rate, principal, term, interest_method, interval
     * @return array
     */
    function prepare_edited_contract($stored, $schedule_rows, $proposed) {
        $lid = isset($stored['LID']) ? $stored['LID'] : 'CHK';
        $amortises = $this->stored_contract_amortises(
            isset($stored['installment_amount']) ? $stored['installment_amount'] : 0,
            isset($stored['rate']) ? $stored['rate'] : 0,
            isset($stored['term']) ? $stored['term'] : 0,
            isset($stored['principal']) ? $stored['principal'] : 0,
            isset($stored['interest_method']) ? $stored['interest_method'] : 1,
            isset($stored['interval']) ? $stored['interval'] : 1,
            $lid,
            isset($stored['product_type']) ? $stored['product_type'] : null,
            isset($stored['product_name']) ? $stored['product_name'] : null
        );
        if (!$this->terms_can_be_edited(
            isset($stored['disburse']) ? $stored['disburse'] : 0,
            isset($stored['edit']) ? $stored['edit'] : 0,
            $schedule_rows,
            $amortises
        )) {
            return array(
                'ok' => false,
                'reason' => 'locked',
                'amortises' => $amortises,
            );
        }

        $quote = $this->quote_contract(
            isset($proposed['rate']) ? $proposed['rate'] : 0,
            isset($proposed['principal']) ? $proposed['principal'] : 0,
            isset($proposed['term']) ? $proposed['term'] : 0,
            isset($proposed['interest_method']) ? $proposed['interest_method'] : 1,
            isset($proposed['interval']) ? $proposed['interval'] : 1,
            $lid,
            isset($proposed['product_type']) ? $proposed['product_type'] : null,
            isset($proposed['product_name']) ? $proposed['product_name'] : null
        );
        $quote['amortises'] = $amortises;
        return $quote;
    }

}
