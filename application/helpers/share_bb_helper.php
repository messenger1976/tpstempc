<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Member Share beginning balances: file parsing, amount conversion and
 * name comparison. Pure functions (no database) so they can be unit tested.
 *
 * The schedule file ("SCHEDULE OF PAID-UP CAPITAL ... DEPOSIT ON SHARES CAPITAL")
 * has a title block, then a header row containing "MEMBERS NAME" and
 * "ID NUMBER", then one row per member. Column positions are detected from the
 * header row, so a plain CSV with "member_id,name,amount" headers works too.
 */

if (!function_exists('share_bb_split_amount')) {
    /**
     * Split an amount into whole shares and the remaining deposit.
     * Uses fmod + rounding: PHP's % truncates decimals (296.09 % 500 == 296).
     *
     * @return array array(whole_shares, whole_amount, remainder)
     */
    function share_bb_split_amount($amount, $cost_per_share) {
        $amount = round((float) $amount, 2);
        $cost = round((float) $cost_per_share, 2);
        if ($cost <= 0) {
            return array(0, 0.0, $amount);
        }
        $whole = (int) floor(round($amount / $cost, 6));
        $remainder = round($amount - ($whole * $cost), 2);
        // Guard floating point edges (e.g. 999.999999).
        if ($remainder >= $cost - 0.004) {
            $whole++;
            $remainder = round($remainder - $cost, 2);
        }
        if ($remainder < 0) {
            $remainder = 0.0;
        }
        return array($whole, round($whole * $cost, 2), $remainder);
    }
}

if (!function_exists('share_bb_norm_name')) {
    /**
     * Upper-case letters/digits only, parenthesised maiden names removed.
     */
    function share_bb_norm_name($name) {
        $name = (string) $name;
        $name = preg_replace('/\([^)]*\)/', ' ', $name);
        $name = function_exists('mb_strtoupper') ? mb_strtoupper($name, 'UTF-8') : strtoupper($name);
        $clean = preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
        if ($clean === null) {
            $clean = preg_replace('/[^A-Z0-9]+/', '', $name);
        }
        return (string) $clean;
    }
}

if (!function_exists('share_bb_name_similarity')) {
    /**
     * 0..1 similarity between the sheet name ("LAST, FIRST") and the DB name.
     * Best of "LAST FIRST MIDDLE" and "LAST FIRST".
     */
    function share_bb_name_similarity($sheet_name, $lastname, $firstname, $middlename = '') {
        $sheet = share_bb_norm_name($sheet_name);
        if ($sheet === '') {
            return 1.0; // nothing to compare
        }
        $best = 0.0;
        $cands = array(
            share_bb_norm_name($lastname . ' ' . $firstname . ' ' . $middlename),
            share_bb_norm_name($lastname . ' ' . $firstname),
            share_bb_norm_name($firstname . ' ' . $lastname),
        );
        foreach ($cands as $cand) {
            if ($cand === '') {
                continue;
            }
            if ($cand === $sheet) {
                return 1.0;
            }
            similar_text($sheet, $cand, $pct);
            $best = max($best, $pct / 100);
        }
        return round($best, 3);
    }
}

if (!function_exists('share_bb_parse_amount')) {
    /**
     * Parse an amount cell. Returns float, or NULL when blank, or FALSE when invalid.
     */
    function share_bb_parse_amount($value) {
        if ($value === null) {
            return NULL;
        }
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }
        $s = trim((string) $value);
        if ($s === '') {
            return NULL;
        }
        $neg = false;
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $neg = true;
            $s = $m[1];
        }
        $s = str_replace(array(',', ' ', 'PHP', 'Php', "\xE2\x82\xB1"), '', $s);
        if ($s === '' || !is_numeric($s)) {
            return FALSE;
        }
        $n = round((float) $s, 2);
        return $neg ? -$n : $n;
    }
}

if (!function_exists('share_bb_cell_text')) {
    function share_bb_cell_text($value) {
        if ($value === null) {
            return '';
        }
        if (is_float($value) && floor($value) == $value) {
            $value = (string) (int) $value;
        }
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }
}

if (!function_exists('share_bb_detect_columns')) {
    /**
     * Find the header row and the member-id / name / amount columns.
     *
     * @param array $grid rows of cell values (0-based)
     * @return array|null array('header_row'=>i, 'id'=>col, 'name'=>col|null, 'amount'=>col, 'first'=>col|null, 'last'=>col|null)
     */
    function share_bb_detect_columns($grid) {
        $limit = min(count($grid), 40);
        for ($i = 0; $i < $limit; $i++) {
            $row = $grid[$i];
            if (!is_array($row)) {
                continue;
            }
            $id_cols = array();
            $name_col = null;
            $amount_col = null;
            $first_col = null;
            $last_col = null;
            $member_id_cols = array();
            foreach ($row as $c => $v) {
                $t = strtoupper(share_bb_cell_text($v));
                if ($t === '') {
                    continue;
                }
                if ($t === 'ID NUMBER' || $t === 'ID NO' || $t === 'MEMBER ID' || $t === 'MEMBER_ID' || $t === 'MEMBERID' || $t === 'MEMBER NO') {
                    $id_cols[] = $c;
                }
                if ($t === 'MEMBERS ID' || $t === 'MEMBERS ID NO') {
                    $member_id_cols[] = $c;
                }
                if ($name_col === null && (strpos($t, 'MEMBERS NAME') !== false || strpos($t, 'MEMBER NAME') !== false || $t === 'NAME')) {
                    $name_col = $c;
                }
                if ($first_col === null && $t === 'FIRST NAME') {
                    $first_col = $c;
                }
                if ($last_col === null && $t === 'LAST NAME') {
                    $last_col = $c;
                }
                if ($amount_col === null && (strpos($t, 'BALANCE') !== false || strpos($t, 'AMOUNT') !== false || strpos($t, 'DEPOSIT ON SHARES') !== false)) {
                    $amount_col = $c;
                }
            }
            $id_col = null;
            if (!empty($id_cols)) {
                $id_col = $id_cols[0];
            }
            if ($id_col === null || $amount_col === null) {
                // Simple layout: header row with member id + amount only.
                $simple_id = null;
                $simple_amt = null;
                foreach ($row as $c => $v) {
                    $t = strtoupper(share_bb_cell_text($v));
                    if ($simple_id === null && in_array($t, array('MEMBER_ID', 'MEMBER ID', 'ID', 'MEMBERS ID'), true)) {
                        $simple_id = $c;
                    }
                    if ($simple_amt === null && (strpos($t, 'AMOUNT') !== false || strpos($t, 'BALANCE') !== false)) {
                        $simple_amt = $c;
                    }
                }
                if ($simple_id !== null && $simple_amt !== null) {
                    return array('header_row' => $i, 'id' => $simple_id, 'name' => $name_col, 'amount' => $simple_amt, 'first' => $first_col, 'last' => $last_col);
                }
                continue;
            }
            return array('header_row' => $i, 'id' => $id_col, 'name' => $name_col, 'amount' => $amount_col, 'first' => $first_col, 'last' => $last_col);
        }
        return null;
    }
}

if (!function_exists('share_bb_extract_rows')) {
    /**
     * Extract member rows from a grid.
     *
     * A data row has a numeric NO in column A (schedule layout) or, when there is
     * no NO column, a non-empty member id. Totals / treasury / variance rows are
     * skipped because they have no numeric NO.
     *
     * @return array array('ok'=>bool, 'error'=>string, 'rows'=>array, 'columns'=>array,
     *                     'sheet_total'=>float|null, 'as_of_text'=>string)
     */
    function share_bb_extract_rows($grid) {
        $out = array('ok' => false, 'error' => '', 'rows' => array(), 'columns' => array(), 'sheet_total' => null, 'as_of_text' => '');
        if (!is_array($grid) || empty($grid)) {
            $out['error'] = 'The file is empty.';
            return $out;
        }
        $cols = share_bb_detect_columns($grid);
        if ($cols === null) {
            $out['error'] = 'Could not find the header row (expected columns "ID NUMBER" and a balance/amount column).';
            return $out;
        }
        $out['columns'] = $cols;

        // Title block: look for a date like "December 31, 2024" and a control total.
        for ($i = 0; $i < $cols['header_row']; $i++) {
            foreach ((array) $grid[$i] as $v) {
                $t = share_bb_cell_text($v);
                if ($out['as_of_text'] === '' && preg_match('/^[A-Za-z]+\s+\d{1,2},\s*\d{4}$/', $t)) {
                    $out['as_of_text'] = $t;
                }
            }
        }

        $header = (array) $grid[$cols['header_row']];
        $has_no = false;
        foreach ($header as $c => $v) {
            if (strtoupper(share_bb_cell_text($v)) === 'NO') {
                $has_no = true;
                $no_col = $c;
                break;
            }
        }

        $n = count($grid);
        for ($i = $cols['header_row'] + 1; $i < $n; $i++) {
            $row = (array) $grid[$i];
            $get = function ($c) use ($row) {
                return ($c !== null && array_key_exists($c, $row)) ? $row[$c] : null;
            };
            $member_id = share_bb_cell_text($get($cols['id']));
            $name = share_bb_cell_text($get($cols['name']));
            if ($name === '' && $cols['last'] !== null) {
                $name = trim(share_bb_cell_text($get($cols['last'])) . ', ' . share_bb_cell_text($get($cols['first'])), ', ');
            }

            if ($has_no) {
                $no = $get($no_col);
                if (!is_numeric($no) || share_bb_cell_text($no) === '') {
                    // Not a member row. Capture the sheet's own total if present.
                    if ($out['rows'] && $out['sheet_total'] === null) {
                        $amt = share_bb_parse_amount($get($cols['amount']));
                        if (is_float($amt) && $member_id === '' && $name === '') {
                            // first bare total after the data
                            $out['sheet_total'] = $amt;
                        }
                    }
                    continue;
                }
            } else {
                if ($member_id === '' && $name === '') {
                    continue;
                }
                if ($member_id === '' && stripos($name, 'total') !== false) {
                    continue;
                }
            }

            $amount = share_bb_parse_amount($get($cols['amount']));
            $out['rows'][] = array(
                'row_no' => $i + 1,
                'member_id' => $member_id,
                'sheet_name' => $name,
                'amount' => $amount,
                'raw_amount' => share_bb_cell_text($get($cols['amount'])),
            );
        }

        // Control total in the title block (e.g. cell D6 = 100510.11): the value in the
        // amount column above the header row. It wins over totals found below the data.
        for ($i = 0; $i < $cols['header_row']; $i++) {
            $row = (array) $grid[$i];
            if (isset($row[$cols['amount']]) && is_numeric($row[$cols['amount']])) {
                $out['sheet_total'] = round((float) $row[$cols['amount']], 2);
                break;
            }
        }

        if (empty($out['rows'])) {
            $out['error'] = 'No member rows found below the header row.';
            return $out;
        }
        $out['ok'] = true;
        return $out;
    }
}

if (!function_exists('share_bb_read_csv_grid')) {
    /**
     * CSV file -> grid.
     */
    function share_bb_read_csv_grid($path) {
        $grid = array();
        $fh = @fopen($path, 'r');
        if (!$fh) {
            return $grid;
        }
        $first = fgets($fh);
        if ($first === false) {
            fclose($fh);
            return $grid;
        }
        // Strip UTF-8 BOM and detect delimiter.
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = ',';
        foreach (array(',', ';', "\t") as $d) {
            if (substr_count($first, $d) > substr_count($first, $delim)) {
                $delim = $d;
            }
        }
        rewind($fh);
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        while (($r = fgetcsv($fh, 0, $delim)) !== false) {
            $grid[] = $r;
        }
        fclose($fh);
        return $grid;
    }
}

if (!function_exists('share_bb_read_excel_grid')) {
    /**
     * XLSX / XLS file -> grid of the first worksheet (Sheet1 and others ignored).
     * Uses the PHPExcel library bundled with the app (Excel2007 reader).
     *
     * @return array array('ok'=>bool,'error'=>string,'grid'=>array,'sheet'=>string)
     */
    function share_bb_read_excel_grid($path) {
        $out = array('ok' => false, 'error' => '', 'grid' => array(), 'sheet' => '');
        if (!class_exists('PHPExcel', false)) {
            require_once APPPATH . 'libraries/excel/PHPExcel.php';
        }
        $prev = error_reporting();
        // Bundled PHPExcel raises PHP 7.4 notices on numeric cells; they are harmless.
        error_reporting($prev & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
        try {
            $type = PHPExcel_IOFactory::identify($path);
            $reader = PHPExcel_IOFactory::createReader($type);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
            $sheet = $book->getSheet(0);
            $out['sheet'] = $sheet->getTitle();
            $max_row = (int) $sheet->getHighestRow();
            $max_col = PHPExcel_Cell::columnIndexFromString($sheet->getHighestColumn());
            $max_col = min($max_col, 30);
            for ($r = 1; $r <= $max_row; $r++) {
                $row = array();
                for ($c = 0; $c < $max_col; $c++) {
                    $cell = $sheet->getCellByColumnAndRow($c, $r);
                    $v = $cell->getValue();
                    if (is_string($v) && strlen($v) > 0 && $v[0] === '=') {
                        // Formula: use the cached calculated value when available.
                        try {
                            $v = $cell->getOldCalculatedValue();
                        } catch (Exception $e) {
                            $v = null;
                        }
                    }
                    if (is_object($v)) {
                        $v = (string) $v;
                    }
                    $row[$c] = $v;
                }
                $out['grid'][] = $row;
            }
            $out['ok'] = true;
        } catch (Exception $e) {
            $out['error'] = 'Could not read the Excel file: ' . $e->getMessage();
        }
        error_reporting($prev);
        return $out;
    }
}

if (!function_exists('share_balance_asof_rows')) {
    /**
     * Build member share balance rows from ledger balances as of a date.
     *
     * @param array $ledger rows/objects with PID, member_id, balance, last_trans
     * @param array $members keyed by "PID|member_id" (or member_id) with name/status info
     * @param float $cost cost per share
     * @param array $opts hide_zero (bool), include_inactive (bool), sort (name|id)
     * @return array array('rows'=>..., 'summary'=>...)
     */
    function share_balance_asof_rows($ledger, $members, $cost, $opts = array()) {
        $hide_zero = !empty($opts['hide_zero']);
        $include_inactive = !empty($opts['include_inactive']);
        $sort = isset($opts['sort']) && $opts['sort'] === 'id' ? 'id' : 'name';

        $rows = array();
        $summary = array(
            'members' => 0, 'shares' => 0, 'paid_up' => 0.0, 'deposit' => 0.0, 'total' => 0.0,
            'negative_members' => 0, 'negative_total' => 0.0, 'inactive_hidden' => 0, 'zero_hidden' => 0,
            'members_with_shares' => 0, 'members_deposit_only' => 0,
        );

        foreach ($ledger as $l) {
            $l = (object) $l;
            $pid = isset($l->PID) ? $l->PID : '';
            $mid = trim((string) $l->member_id);
            $key = $pid . '|' . $mid;
            $m = null;
            if (isset($members[$key])) {
                $m = (object) $members[$key];
            } elseif (isset($members[$mid])) {
                $m = (object) $members[$mid];
            }

            $inactive = false;
            if ($m !== null) {
                $status = isset($m->status) ? (int) $m->status : 1;
                $none = isset($m->none_member) ? (int) $m->none_member : 0;
                $inactive = ($status != 1) || ($none == 1);
            }
            if ($inactive && !$include_inactive) {
                $summary['inactive_hidden']++;
                continue;
            }

            $balance = round((float) $l->balance, 2);
            if ($balance < -0.004) {
                $summary['negative_members']++;
                $summary['negative_total'] += $balance;
            }
            if ($hide_zero && abs($balance) < 0.005) {
                $summary['zero_hidden']++;
                continue;
            }

            $split = share_bb_split_amount(max($balance, 0), $cost);
            $name = '';
            if ($m !== null) {
                $name = isset($m->name) ? trim($m->name) : trim((isset($m->lastname) ? $m->lastname : '') . ', ' . (isset($m->firstname) ? $m->firstname : '') . ' ' . (isset($m->middlename) ? $m->middlename : ''));
                $name = preg_replace('/\s+/', ' ', $name);
            }
            $rows[] = array(
                'PID' => $pid,
                'member_id' => $mid,
                'name' => $name !== '' ? $name : '(member record not found)',
                'sort_name' => $m !== null && isset($m->lastname) ? trim($m->lastname . ' ' . $m->firstname) : $name,
                'inactive' => $inactive,
                'shares' => (int) $split[0],
                'paid_up' => (float) $split[1],
                'deposit' => (float) $split[2],
                'total' => $balance,
                'last_trans' => isset($l->last_trans) ? $l->last_trans : null,
            );
            $summary['members']++;
            $summary['shares'] += (int) $split[0];
            $summary['paid_up'] += (float) $split[1];
            $summary['deposit'] += (float) $split[2];
            $summary['total'] += $balance;
            if ($split[0] > 0) {
                $summary['members_with_shares']++;
            } elseif ($balance > 0.004) {
                $summary['members_deposit_only']++;
            }
        }

        usort($rows, function ($a, $b) use ($sort) {
            if ($sort === 'id') {
                $c = strnatcasecmp($a['member_id'], $b['member_id']);
                return $c !== 0 ? $c : strcasecmp($a['sort_name'], $b['sort_name']);
            }
            $c = strcasecmp($a['sort_name'], $b['sort_name']);
            return $c !== 0 ? $c : strnatcasecmp($a['member_id'], $b['member_id']);
        });

        foreach (array('paid_up', 'deposit', 'total', 'negative_total') as $k) {
            $summary[$k] = round($summary[$k], 2);
        }
        return array('rows' => $rows, 'summary' => $summary);
    }
}


if (!function_exists('share_bb_pending_dir')) {
    /**
     * Folder that holds uploaded beginning-balance files and their pending data.
     */
    function share_bb_pending_dir() {
        return rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'share_bb' . DIRECTORY_SEPARATOR;
    }
}

if (!function_exists('share_bb_pending_prepare_dir')) {
    /**
     * Create the upload folder and block direct web access to the files in it.
     */
    function share_bb_pending_prepare_dir($dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $ht = $dir . '.htaccess';
        if (!is_file($ht)) {
            $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
                . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
            @file_put_contents($ht, $rules);
        }
        $index = $dir . 'index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
        return is_writable($dir);
    }
}

if (!function_exists('share_bb_pending_token_valid')) {
    function share_bb_pending_token_valid($token) {
        return is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) === 1;
    }
}

if (!function_exists('share_bb_pending_file')) {
    function share_bb_pending_file($dir, $token) {
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'pending_' . $token . '.php';
    }
}

if (!function_exists('share_bb_pending_save')) {
    /**
     * Save the parsed upload on the server. The session only keeps the token,
     * because the session is stored in a browser cookie that cannot hold all rows.
     *
     * @return string|false token on success
     */
    function share_bb_pending_save($dir, array $pending, $user_id) {
        if (!share_bb_pending_prepare_dir($dir)) {
            return false;
        }
        try {
            $token = bin2hex(random_bytes(16));
        } catch (Exception $e) {
            $token = md5(uniqid('', true) . mt_rand());
        }
        $pending['user_id'] = (int) $user_id;
        $pending['saved_at'] = time();
        $body = "<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>\n" . serialize($pending);
        $file = share_bb_pending_file($dir, $token);
        if (@file_put_contents($file, $body, LOCK_EX) === false) {
            return false;
        }
        return $token;
    }
}

if (!function_exists('share_bb_pending_load')) {
    /**
     * Load a pending upload saved by share_bb_pending_save().
     * Returns null when the token is invalid, the file is missing, or it belongs to another user.
     */
    function share_bb_pending_load($dir, $token, $user_id) {
        if (!share_bb_pending_token_valid($token)) {
            return null;
        }
        $file = share_bb_pending_file($dir, $token);
        if (!is_file($file)) {
            return null;
        }
        $body = @file_get_contents($file);
        if ($body === false) {
            return null;
        }
        $pos = strpos($body, "\n");
        if ($pos === false) {
            return null;
        }
        $data = @unserialize(substr($body, $pos + 1));
        if (!is_array($data) || empty($data['rows']) || !is_array($data['rows'])) {
            return null;
        }
        if (!isset($data['user_id']) || (int) $data['user_id'] !== (int) $user_id) {
            return null;
        }
        $base = realpath($dir);
        if (!empty($data['path'])) {
            $real = realpath($data['path']);
            if ($base === false || $real === false || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0) {
                return null;
            }
        }
        $data['token'] = $token;
        return $data;
    }
}

if (!function_exists('share_bb_pending_delete')) {
    function share_bb_pending_delete($dir, $token) {
        if (!share_bb_pending_token_valid($token)) {
            return;
        }
        $file = share_bb_pending_file($dir, $token);
        if (is_file($file)) {
            @unlink($file);
        }
    }
}