<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Member Share beginning balances.
 *
 * URLs (language prefix optional, e.g. /en/share_bb):
 *   share_bb                          upload + batch list + reconciliation
 *   share_bb/upload                   POST file -> preview
 *   share_bb/preview                  preview of the pending upload
 *   share_bb/confirm                  POST -> post the batch
 *   share_bb/batch/{id}               batch detail
 *   share_bb/void_batch/{id}          POST reason -> void the batch
 *   share_bb/rebuild                  rebuild members_share (dry-run diff)
 *   share_bb/rebuild_apply            POST -> apply rebuild
 *
 * Access: administrators, or role Share_beginning_balance (module 4).
 * CLI (local maintenance, same model code as the screen):
 *   php index.php share_bb cli_preview <file>
 *   php index.php share_bb cli_import <file> [confirm_name_review=1]
 *   php index.php share_bb cli_rebuild [apply]
 */
class Share_bb extends CI_Controller {

    private $is_cli = false;

    function __construct() {
        parent::__construct();
        $this->is_cli = (PHP_SAPI === 'cli');
        if ($this->is_cli) {
            // Local CLI maintenance runs as the administrator account.
            $this->session->set_userdata('user_id', 1);
        } elseif (!$this->ion_auth->logged_in()) {
            redirect('auth/login', 'refresh');
        }
        if (!$this->can_manage()) {
            $this->session->set_flashdata('warning', lang('access_denied'));
            redirect(current_lang() . '/dashboard', 'refresh');
        }
        $this->load->model('share_bb_model');
        $this->load->helper('share_bb');
        $this->data['current_title'] = 'Share Beginning Balances';
    }

    private function can_manage() {
        if ($this->is_cli) {
            return true;
        }
        return $this->ion_auth->is_admin() || has_role(4, 'Share_beginning_balance');
    }

    private function url($path = '') {
        return current_lang() . '/share_bb' . ($path !== '' ? '/' . $path : '');
    }

    private function tables_or_redirect() {
        if (!$this->share_bb_model->tables_ready()) {
            $this->session->set_flashdata('warning', 'Tables share_bb_batch / share_bb_batch_row do not exist yet.');
            return false;
        }
        return true;
    }

    function index() {
        $this->data['title'] = 'Share Beginning Balances';
        $this->data['tables_ready'] = $this->share_bb_model->tables_ready();
        $this->data['batches'] = $this->share_bb_model->batches();
        $this->data['as_of'] = Share_bb_model::DEFAULT_AS_OF;
        $this->data['gl'] = $this->share_bb_model->gl_balance(Share_bb_model::GL_ACCOUNT);
        $this->data['bb'] = $this->share_bb_model->bb_subledger_total();
        $this->data['ms'] = $this->share_bb_model->members_share_totals();
        $this->data['pending'] = $this->load_pending();
        $this->data['content'] = 'share/beginning_balance';
        $this->load->view('template', $this->data);
    }

    function upload() {
        if (!$this->tables_or_redirect()) {
            redirect($this->url(), 'refresh');
            return;
        }
        if (empty($_FILES['file']['name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $this->session->set_flashdata('warning', 'Choose an .xlsx or .csv file to upload.');
            redirect($this->url(), 'refresh');
            return;
        }
        $name = $_FILES['file']['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, array('xlsx', 'xls', 'csv'), true)) {
            $this->session->set_flashdata('warning', 'Only .xlsx, .xls or .csv files are supported.');
            redirect($this->url(), 'refresh');
            return;
        }
        $as_of = trim((string) $this->input->post('as_of'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $as_of)) {
            $as_of = Share_bb_model::DEFAULT_AS_OF;
        }

        $dir = share_bb_pending_dir();
        if (!share_bb_pending_prepare_dir($dir)) {
            $this->session->set_flashdata('warning', 'Could not save the uploaded file. The folder uploads/share_bb is not writable.');
            redirect($this->url(), 'refresh');
            return;
        }
        $stored = $dir . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
        if (!move_uploaded_file($_FILES['file']['tmp_name'], $stored)) {
            $this->session->set_flashdata('warning', 'Could not save the uploaded file.');
            redirect($this->url(), 'refresh');
            return;
        }

        $parsed = $this->share_bb_model->read_file($stored, $name);
        if (empty($parsed['ok'])) {
            @unlink($stored);
            $this->session->set_flashdata('warning', $parsed['error']);
            redirect($this->url(), 'refresh');
            return;
        }
        // Replace any earlier pending upload from this session.
        $this->clear_pending();

        // Keep the parsed rows in a file on the server. The session lives in a
        // browser cookie, which is too small for all 424 rows (about 70 KB).
        $token = share_bb_pending_save($dir, array(
            'path' => $stored,
            'file_name' => $name,
            'file_hash' => hash_file('sha256', $stored),
            'as_of' => $as_of,
            'sheet' => isset($parsed['sheet']) ? $parsed['sheet'] : '',
            'sheet_total' => $parsed['sheet_total'],
            'as_of_text' => $parsed['as_of_text'],
            'rows' => $parsed['rows'],
        ), $this->share_bb_model->user_id());
        if ($token === false) {
            @unlink($stored);
            $this->session->set_flashdata('warning', 'Could not save the uploaded data for preview. Check that uploads/share_bb is writable.');
            redirect($this->url(), 'refresh');
            return;
        }
        $this->session->set_userdata('share_bb_pending', array(
            'token' => $token,
            'file_name' => $name,
        ));
        redirect($this->url('preview'), 'refresh');
    }

    /**
     * Pending upload for this session, read from the server-side file.
     * Older sessions that still hold the full rows in the cookie are accepted too.
     */
    private function load_pending() {
        $ref = $this->session->userdata('share_bb_pending');
        if (empty($ref) || !is_array($ref)) {
            return null;
        }
        if (!empty($ref['rows']) && is_array($ref['rows'])) {
            return $ref;
        }
        if (empty($ref['token'])) {
            return null;
        }
        return share_bb_pending_load(share_bb_pending_dir(), $ref['token'], $this->share_bb_model->user_id());
    }

    private function pending_validation(&$pending) {
        $pending = $this->load_pending();
        if (empty($pending) || empty($pending['rows'])) {
            return null;
        }
        return $this->share_bb_model->validate_rows($pending['rows'], $pending['as_of']);
    }

    function preview() {
        $validated = $this->pending_validation($pending);
        if ($validated === null) {
            $this->session->set_flashdata('warning', 'No uploaded file to preview. Upload a file first.');
            redirect($this->url(), 'refresh');
            return;
        }
        $this->data['title'] = 'Preview Share Beginning Balances';
        $this->data['pending'] = $pending;
        $this->data['rows'] = $validated['rows'];
        $this->data['summary'] = $validated['summary'];
        $this->data['gl'] = $this->share_bb_model->gl_balance(Share_bb_model::GL_ACCOUNT);
        $this->data['duplicate_batch'] = $this->share_bb_model->posted_batch_by_hash($pending['file_hash']);
        $this->data['content'] = 'share/beginning_balance_preview';
        $this->load->view('template', $this->data);
    }

    function cancel() {
        $this->clear_pending();
        redirect($this->url(), 'refresh');
    }

    private function clear_pending() {
        $ref = $this->session->userdata('share_bb_pending');
        $pending = $this->load_pending();
        if (!empty($pending['path']) && is_file($pending['path'])) {
            @unlink($pending['path']);
        }
        if (is_array($ref) && !empty($ref['token'])) {
            share_bb_pending_delete(share_bb_pending_dir(), $ref['token']);
        }
        $this->session->unset_userdata('share_bb_pending');
    }

    function confirm() {
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect($this->url(), 'refresh');
            return;
        }
        $validated = $this->pending_validation($pending);
        if ($validated === null) {
            $this->session->set_flashdata('warning', 'No uploaded file to post. Upload a file first.');
            redirect($this->url(), 'refresh');
            return;
        }
        $confirmed = $this->input->post('confirm_row');
        $result = $this->share_bb_model->post_batch(array(
            'file_name' => $pending['file_name'],
            'file_hash' => $pending['file_hash'],
        ), $validated, is_array($confirmed) ? $confirmed : array(), $pending['as_of']);

        if (!empty($result['success'])) {
            $this->clear_pending();
            $this->session->set_flashdata('message', $result['message']);
            redirect($this->url('batch/' . $result['batch_id']), 'refresh');
            return;
        }
        $this->session->set_flashdata('warning', $result['message']);
        redirect($this->url('preview'), 'refresh');
    }

    function batch($id = null) {
        $batch = $id ? $this->share_bb_model->batch($id) : null;
        if (!$batch) {
            $this->session->set_flashdata('warning', 'Batch not found.');
            redirect($this->url(), 'refresh');
            return;
        }
        $this->data['title'] = 'Share Beginning Balance Batch ' . $batch->batch_no;
        $this->data['batch'] = $batch;
        $this->data['rows'] = $this->share_bb_model->batch_rows($batch->id);
        $this->data['gl'] = $this->share_bb_model->gl_balance(Share_bb_model::GL_ACCOUNT);
        $this->data['content'] = 'share/beginning_balance_batch';
        $this->load->view('template', $this->data);
    }

    function void_batch($id = null) {
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect($this->url(), 'refresh');
            return;
        }
        $result = $this->share_bb_model->void_batch($id, $this->input->post('void_reason'));
        $this->session->set_flashdata(!empty($result['success']) ? 'message' : 'warning', $result['message']);
        redirect($this->url('batch/' . (int) $id), 'refresh');
    }

    function rebuild() {
        $this->data['title'] = 'Rebuild Member Share Balances';
        $this->data['result'] = $this->share_bb_model->rebuild(true);
        $this->data['ms'] = $this->share_bb_model->members_share_totals();
        $this->data['content'] = 'share/beginning_balance_rebuild';
        $this->load->view('template', $this->data);
    }

    function rebuild_apply() {
        if (strtoupper($this->input->server('REQUEST_METHOD')) !== 'POST') {
            redirect($this->url('rebuild'), 'refresh');
            return;
        }
        $result = $this->share_bb_model->rebuild(false);
        $this->session->set_flashdata(!empty($result['success']) ? 'message' : 'warning', $result['message']);
        redirect($this->url('rebuild'), 'refresh');
    }

    // ------------------------------------------------------------------
    // CLI (local maintenance only)
    // ------------------------------------------------------------------

    private function cli_only() {
        if (!$this->is_cli) {
            show_error('CLI only', 403);
            exit;
        }
    }

    private function cli_load($file, $as_of) {
        $parsed = $this->share_bb_model->read_file($file, basename($file));
        if (empty($parsed['ok'])) {
            echo 'ERROR: ' . $parsed['error'] . "\n";
            exit(1);
        }
        $validated = $this->share_bb_model->validate_rows($parsed['rows'], $as_of);
        return array($parsed, $validated);
    }

    private function cli_report($parsed, $validated) {
        $s = $validated['summary'];
        echo 'sheet=' . $parsed['sheet'] . ' sheet_total=' . var_export($parsed['sheet_total'], true) . ' as_of_text=' . $parsed['as_of_text'] . "\n";
        echo 'summary=' . json_encode($s) . "\n";
        foreach ($validated['rows'] as $r) {
            if ($r['status'] !== 'MATCHED') {
                echo '  row ' . $r['row_no'] . ' ' . $r['member_id'] . ' [' . $r['sheet_name'] . '] db=[' . $r['db_name'] . '] PID=' . var_export($r['PID'], true) . ' amount=' . $r['amount'] . ' ' . $r['status'] . ' ' . $r['message'] . "\n";
            }
        }
        $gl = $this->share_bb_model->gl_balance(Share_bb_model::GL_ACCOUNT);
        echo 'GL ' . Share_bb_model::GL_ACCOUNT . ' balance=' . number_format($gl['balance'], 2, '.', '') . ' lines=' . $gl['lines'] . "\n";
    }

    function cli_preview($file = null, $as_of = null) {
        $this->cli_only();
        $as_of = $as_of ? $as_of : Share_bb_model::DEFAULT_AS_OF;
        list($parsed, $validated) = $this->cli_load($file, $as_of);
        $this->cli_report($parsed, $validated);
        $dup = $this->share_bb_model->posted_batch_by_hash(hash_file('sha256', $file));
        echo 'already_imported=' . ($dup ? $dup->batch_no : 'no') . "\n";
    }

    function cli_import($file = null, $confirm_review = 0, $as_of = null) {
        $this->cli_only();
        $as_of = $as_of ? $as_of : Share_bb_model::DEFAULT_AS_OF;
        list($parsed, $validated) = $this->cli_load($file, $as_of);
        $this->cli_report($parsed, $validated);
        $confirmed = array();
        if ((int) $confirm_review === 1) {
            foreach ($validated['rows'] as $r) {
                if ($r['status'] === 'NAME_REVIEW') {
                    $confirmed[] = $r['row_no'];
                }
            }
        }
        $result = $this->share_bb_model->post_batch(array(
            'file_name' => basename($file),
            'file_hash' => hash_file('sha256', $file),
        ), $validated, $confirmed, $as_of);
        echo 'result=' . json_encode($result) . "\n";
    }

    function cli_rebuild($mode = 'dry') {
        $this->cli_only();
        $apply = ($mode === 'apply');
        $res = $this->share_bb_model->rebuild(!$apply);
        echo ($apply ? 'APPLY' : 'DRY RUN') . ': ' . $res['message'] . "\n";
        echo 'cost_per_share=' . $res['cost'] . ' tx_counted=' . $res['tx_count'] . ' members=' . $res['members']
            . ' ledger_total=' . number_format($res['ledger_total'], 2, '.', '')
            . ' current_members_share_total=' . number_format($res['current_total'], 2, '.', '')
            . ' changed=' . $res['changed'] . ' inserted=' . $res['inserted'] . "\n";
        $shown = 0;
        foreach ($res['rows'] as $r) {
            if ($r['action'] === 'unchanged') {
                continue;
            }
            $shown++;
            if ($shown <= 12 || $r['PID'] == 0) {
                echo '  ' . $r['action'] . ' PID=' . $r['PID'] . ' ' . $r['member_id'] . ' ' . $r['name']
                    . ' tx=' . $r['tx'] . ' ledger=' . number_format($r['ledger_balance'], 2, '.', '')
                    . ' current=' . var_export($r['current_total'], true)
                    . ' -> shares=' . $r['new_share'] . ' amount=' . number_format($r['new_amount'], 2, '.', '')
                    . ' remain=' . number_format($r['new_remain'], 2, '.', '') . ($r['negative'] ? ' NEGATIVE' : '') . "\n";
            }
        }
        echo 'members_share now: ' . json_encode($this->share_bb_model->members_share_totals()) . "\n";
    }
}
