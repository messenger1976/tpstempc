function cdSlEscape(text) {
    return $('<div/>').text(text || '').html();
}
function cdSlMap() {
    var map = (slState && slState.savings_by_coa) ? slState.savings_by_coa : {};
    if (!map || typeof map !== 'object' || Object.prototype.toString.call(map) !== '[object Object]') {
        return {};
    }
    return map;
}
function cdSlKind(account) {
    account = String(account || '');
    var cat = slCatalog || {};
    if ((cat.savings || []).indexOf(account) !== -1) return 'savings';
    if (cat.cbu && account === String(cat.cbu)) return 'cbu';
    if ((cat.share || []).indexOf(account) !== -1) return 'share';
    if ((cat.loan || []).indexOf(account) !== -1) return 'loan';
    return '';
}
function cdSlTexts() {
    return {
        needMember: 'Choose Paid To: Member or Loan Release before using this subsidiary-ledger account.',
        pickSavings: 'Select the member savings account.',
        noSavings: 'This member has no savings account for this GL account. Create the savings account first.',
        noCbu: 'This member has no Capital Build Up (CBU) account. Create the CBU account first.',
        cbuOk: 'Posts to this member\'s CBU subsidiary ledger.',
        noShare: 'Share settings (cost per share) are not configured.',
        shareOk: 'Posts to this member\'s Paid-up Capital subsidiary ledger.',
        loanBlock: 'Loan receivable must be posted on a Loan Release so the loan subsidiary ledger is updated.',
        loanOk: 'The loan subsidiary ledger is updated when this Loan Release is posted.'
    };
}
function cdSlNote($note, text, block) {
    if (!text) {
        $note.attr('data-block', '0').hide().text('');
        return;
    }
    $note.attr('data-block', block ? '1' : '0').css('color', block ? '#c0392b' : '#0e7c69').text(text).show();
}
function cdSlSyncRow($row) {
    if (!$row || !$row.length) return;
    var account = String($row.find('.account-select').val() || '');
    var kind = cdSlKind(account);
    var $wrap = $row.find('.sl-link-wrap');
    if (!$wrap.length) return;
    var $sel = $wrap.find('.savings-account-select');
    var $note = $wrap.find('.sl-link-note');
    var $type = $wrap.find('.sl-link-type');
    var $pid = $wrap.find('.sl-line-pid');
    var $mid = $wrap.find('.sl-line-mid');
    var texts = cdSlTexts();
    var member = slState || {};
    var hasMember = !!String(member.pid || '');
    var preferred = $wrap.attr('data-savings') || '';
    function clearRow() {
        $sel.show().prop('disabled', false).html('<option value=""></option>').val('');
        $type.val('');
        $pid.val('');
        $mid.val('');
        cdSlNote($note, '', false);
        $wrap.hide();
    }
    if (!kind) {
        clearRow();
        return;
    }
    $wrap.show();
    $pid.val(member.pid || '');
    $mid.val(member.member_id || '');
    if (kind === 'loan') {
        $sel.hide().prop('disabled', false).html('<option value=""></option>').val('');
        $type.val('');
        if (String($('#paid_to_type').val() || '') === 'loan_release') {
            cdSlNote($note, texts.loanOk, false);
        } else {
            cdSlNote($note, texts.loanBlock, true);
        }
        return;
    }
    if (!hasMember) {
        $sel.show().prop('disabled', true).html('<option value=""></option>').val('');
        $type.val('');
        cdSlNote($note, texts.needMember, true);
        return;
    }
    if (kind === 'savings') {
        var list = cdSlMap()[account] || [];
        var html = '<option value="">' + cdSlEscape(texts.pickSavings) + '</option>';
        for (var i = 0; i < list.length; i++) {
            html += '<option value="' + cdSlEscape(list[i].account) + '">' + cdSlEscape(list[i].label || list[i].account) + '</option>';
        }
        $sel.show().prop('disabled', list.length === 0).html(html);
        if (preferred && $sel.find('option').filter(function(){ return String($(this).val()) === String(preferred); }).length) {
            $sel.val(String(preferred));
        } else if (list.length === 1) {
            $sel.val(String(list[0].account));
        } else {
            $sel.val('');
        }
        $wrap.attr('data-savings', $sel.val() || '');
        $type.val($sel.val() ? 'savings' : '');
        if (list.length === 0) {
            cdSlNote($note, texts.noSavings, true);
        } else if (!$sel.val()) {
            cdSlNote($note, texts.pickSavings, true);
        } else {
            cdSlNote($note, '', false);
        }
        return;
    }
    // CBU / share: one subsidiary ledger per member, so show it as a single
    // fixed option in the same picker the savings lines use. The option value
    // stays "" and the select stays enabled, so savings_account[] still posts
    // one (empty) entry per row and the backend keeps savings_account NULL.
    $wrap.attr('data-savings', '');
    if (kind === 'cbu') {
        $type.val('cbu');
        if (member.cbu_open) {
            cdSlShowFixedLedger($sel, cdSlLedgerLabel('cbu', member));
            cdSlNote($note, '', false);
        } else {
            $sel.hide().prop('disabled', false).html('<option value=""></option>').val('');
            cdSlNote($note, texts.noCbu, true);
        }
        return;
    }
    if (kind === 'share') {
        $type.val('share');
        if (member.share_configured) {
            cdSlShowFixedLedger($sel, cdSlLedgerLabel('share', member));
            cdSlNote($note, '', false);
        } else {
            $sel.hide().prop('disabled', false).html('<option value=""></option>').val('');
            cdSlNote($note, texts.noShare, true);
        }
    }
}
function cdSlShowFixedLedger($sel, label) {
    $sel.show().prop('disabled', false).html('<option value="" selected>' + cdSlEscape(label) + '</option>').val('');
}
function cdSlAmount(value) {
    var n = parseFloat(value);
    if (isNaN(n)) n = 0;
    var parts = n.toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return parts.join('.');
}
function cdSlLedgerLabel(kind, member) {
    member = member || {};
    var ready = (kind === 'cbu') ? member.cbu_label : member.share_label;
    if (ready) return String(ready);
    var pid = String(member.pid || '');
    var mid = String((kind === 'cbu' && member.cbu_member_id) ? member.cbu_member_id : (member.member_id || ''));
    var balance = (kind === 'cbu') ? member.cbu_balance : member.share_balance;
    var title = (kind === 'cbu') ? 'Capital Build Up' : 'Paid-up Capital';
    return title + ' \u2014 ' + (mid || pid) + ' (PID ' + pid + ') \u2014 ' + cdSlAmount(balance);
}
function cdSlSyncAll() {
    $('#lineItemsTable tbody tr.line-item').each(function(){ cdSlSyncRow($(this)); });
}
function cdSlLinkHtml(savingsAccount) {
    var saved = cdSlEscape(savingsAccount || '');
    return '<div class="sl-link-wrap" style="display:none;" data-savings="' + saved + '" data-link-type="">' +
        '<label class="control-label">Member subsidiary ledger</label>' +
        '<select class="form-control savings-account-select" name="savings_account[]"><option value=""></option></select>' +
        '<input type="hidden" name="link_type[]" class="sl-link-type" value=""/>' +
        '<input type="hidden" name="line_member_pid[]" class="sl-line-pid" value=""/>' +
        '<input type="hidden" name="line_member_id[]" class="sl-line-mid" value=""/>' +
        '<p class="help-block sl-link-note" data-block="0" style="display:none;"></p></div>';
}
function cdSlLoadMember(pid, memberId, lid, cb) {
    $.getJSON(slOptionsUrl, { pid: pid || '', member_id: memberId || '', lid: lid || '' }, function(res) {
        if (res && res.success) {
            slState = res;
        }
        if (cb) cb();
    }).fail(function(){ if (cb) cb(); });
}
function cdSlFirstError() {
    var message = '';
    $('#lineItemsTable tbody tr.line-item').each(function(){
        if (message) return;
        var $note = $(this).find('.sl-link-note');
        if ($note.attr('data-block') === '1' && $.trim($note.text())) {
            message = $.trim($note.text());
        }
    });
    return message;
}
$(document).on('change', '.account-select', function(){
    cdSlSyncRow($(this).closest('tr'));
});
$(document).on('change', '.savings-account-select', function(){
    var $wrap = $(this).closest('.sl-link-wrap');
    var $changedRow = $(this).closest('tr');
    var changedKind = cdSlKind(String($changedRow.find('.account-select').val() || ''));
    if (changedKind === 'cbu' || changedKind === 'share') {
        // Fixed single-ledger picker: never remember a value for savings_account.
        $wrap.attr('data-savings', '');
        cdSlSyncRow($changedRow);
        return;
    }
    $wrap.attr('data-savings', $(this).val() || '');
    cdSlSyncRow($(this).closest('tr'));
});
cdSlSyncAll();
