# -*- coding: utf-8 -*-
import importlib.util
from pathlib import Path

spec = importlib.util.spec_from_file_location(
    "rep", r"C:\xampp\htdocs\tapstemco\tools\repair_mso_sheet_c_blue_chains.py"
)
rep = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rep)

TARGETS = [
    "M-2024-12-00130",  # Gundilina 1355.80
    "M-2024-12-00216",  # Rose Marie 252.00
    "M-2024-12-00301",  # Elizabeth 547.54
    "M-2024-12-00302",  # Jimjhun 2044.50
    "M-2024-12-00349",  # Rogenlita 1784.58
]

book, _ordered = rep.load_book()
by_or = rep.load_accounts()


def esc(s):
    return str(s).replace("'", "''")


def emit_block(acct):
    bname, bamt = book[acct]
    row = by_or.get(acct)
    if not row:
        return "-- MISSING ACCOUNT %s %s\n" % (acct, bname)
    mid = row["member_id"]
    cname = row["member_name"]
    lines = []
    lines.append("-- ---------------------------------------------------------------------------")
    lines.append("-- %s | %s | book %.2f" % (acct, cname, bamt))
    lines.append("-- ---------------------------------------------------------------------------")
    lines.append(
        "SELECT 'PRE_%s' AS step, ma.id, ma.member_id, ROUND(ma.balance,2) bal,"
        % acct.replace("-", "_")
    )
    lines.append("       st.receipt, ROUND(IFNULL(st.amount,0),2) bb, st.customer_name,")
    lines.append(
        "       (SELECT ROUND(g.credit,2) FROM general_ledger g "
        "WHERE g.PIN=105 AND g.refferenceID=st.receipt AND g.account=21120 LIMIT 1) gl20"
    )
    lines.append("FROM members_account ma")
    lines.append(
        "LEFT JOIN savings_transaction st ON st.account=ma.id "
        "AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105"
    )
    lines.append(
        "WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.old_members_acct='%s'" % acct
    )
    lines.append("ORDER BY ma.status DESC, ma.id;")
    lines.append(
        "-- If bal/bb/gl already = %.2f with correct name, SKIP this block." % bamt
    )
    lines.append("")
    lines.append("UPDATE savings_transaction st")
    lines.append("JOIN members_account ma ON ma.id=st.account AND ma.PIN=st.PIN")
    lines.append(
        "SET st.amount=%.2f, st.customer_name='%s', st.previous_balance=0"
        % (bamt, esc(cname))
    )
    lines.append("WHERE st.PIN=105 AND st.system_comment='BEGINNING BALANCE'")
    lines.append(
        "  AND ma.old_members_acct='%s' AND ma.member_id='%s';" % (acct, mid)
    )
    lines.append("")
    lines.append("UPDATE general_ledger g")
    lines.append(
        "JOIN savings_transaction st ON st.receipt=g.refferenceID AND st.PIN=g.PIN "
        "AND st.system_comment='BEGINNING BALANCE'"
    )
    lines.append("JOIN members_account ma ON ma.id=st.account AND ma.PIN=g.PIN")
    lines.append("SET g.credit=%.2f, g.member_id='%s'," % (bamt, mid))
    lines.append(
        "    g.description=CONCAT('Savings Beginning Balance - %s (Account: ', ma.id, "
        "', Receipt: ', st.receipt, ')')" % esc(cname)
    )
    lines.append("WHERE g.PIN=105 AND g.account=21120")
    lines.append(
        "  AND ma.old_members_acct='%s' AND ma.member_id='%s';" % (acct, mid)
    )
    lines.append("")
    lines.append(
        "-- If no BB ST/GL existed, insert (safe if UPDATE above matched 0 rows):"
    )
    lines.append("INSERT INTO savings_transaction")
    lines.append(
        "(receipt, refno, account, account_cat, trans_type, paymethod, cheque_num, "
        "trans_date, amount, previous_balance, comment, system_comment, PID, "
        "customer_name, createdby, PIN)"
    )
    lines.append(
        "SELECT CONCAT('BC', ma.id), '', ma.id, 2017, 'CR', 'ADJUSTMENT', '', "
        "'2024-12-31 08:00:00',"
    )
    lines.append(
        " %.2f, 0, 'Balance - Beginning', 'BEGINNING BALANCE', 0, '%s', 6017, 105"
        % (bamt, esc(cname))
    )
    lines.append("FROM members_account ma")
    lines.append(
        "WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.status=1 "
        "AND ma.old_members_acct='%s' AND ma.member_id='%s'" % (acct, mid)
    )
    lines.append(
        "  AND NOT EXISTS (SELECT 1 FROM savings_transaction s WHERE s.PIN=105 "
        "AND s.account=ma.id AND s.system_comment='BEGINNING BALANCE')"
    )
    lines.append("LIMIT 1;")
    lines.append("")
    lines.append("INSERT INTO general_ledger")
    lines.append(
        "(entryid, refferenceID, journalID, date, account, description, credit, debit, "
        "linkto, fromtable, PID, member_id, customerid, supplierid, balance, "
        "account_type, sub_account_type, paid, invoiceid, LID, PIN)"
    )
    lines.append(
        "SELECT CONCAT('BC', ma.id), st.receipt, 8, '2024-12-31', 21120,"
    )
    lines.append(
        " CONCAT('Savings Beginning Balance - %s (Account: ', ma.id, ', Receipt: ', "
        "st.receipt, ')')," % esc(cname)
    )
    lines.append(
        " %.2f, 0, 'savings_transaction.receipt', 'savings_transaction'," % bamt
    )
    lines.append(
        " 0, '%s', '', '', 0, 20000, 21000, 1, 0, '', 105" % mid
    )
    lines.append("FROM members_account ma")
    lines.append(
        "JOIN savings_transaction st ON st.account=ma.id "
        "AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105"
    )
    lines.append(
        "WHERE ma.PIN=105 AND ma.old_members_acct='%s' AND ma.member_id='%s'"
        % (acct, mid)
    )
    lines.append(
        "  AND NOT EXISTS (SELECT 1 FROM general_ledger g WHERE g.PIN=105 "
        "AND g.account=21120 AND g.refferenceID=st.receipt)"
    )
    lines.append("LIMIT 1;")
    lines.append("")
    lines.append("DELETE st FROM savings_transaction st")
    lines.append("JOIN members_account ma ON ma.id=st.account AND ma.PIN=st.PIN")
    lines.append("WHERE st.PIN=105 AND st.system_comment<>'BEGINNING BALANCE'")
    lines.append(
        "  AND ma.old_members_acct='%s' AND ma.member_id='%s';" % (acct, mid)
    )
    lines.append("")
    lines.append("UPDATE members_account")
    lines.append("SET balance=%.2f, status=1" % bamt)
    lines.append(
        "WHERE PIN=105 AND account_cat=2017 AND old_members_acct='%s' "
        "AND member_id='%s' AND status=1;" % (acct, mid)
    )
    lines.append("")
    return "\n".join(lines)


header = """-- =============================================================================
-- PRODUCTION RUNBOOK — Follow-up twin fixes (PIN 105 / 21120)
-- =============================================================================
-- Targets (book Source):
--   M-2024-12-00130 GUNDILINA CASTRO      1355.80
--   M-2024-12-00216 ROSE MARIE JANDAYAN    252.00
--   M-2024-12-00301 ELIZABETH POLESTICO    547.54
--   M-2024-12-00302 JIMJHUN POLESTICO     2044.50
--   M-2024-12-00349 ROGENLITA TORRES      1784.58
--
-- HOW TO RUN (phpMyAdmin)
-- 1. Backup: general_ledger + savings_transaction + members_account
-- 2. Run PRECHECK — if all 5 already match book, STOP
-- 3. Run ONE block at a time; skip if that PRE_ row already correct
-- 4. Keys: old_members_acct + member_id (not local account id alone)
-- 5. Run VERIFY + Trial Balance as at 2024-12-31 → COA 21120
-- 6. Special (21110) should be unchanged
--
-- If neighbours are still twin-shifted after this, run the broader
-- tools/production_mso_sheet_c_blue_runbook.sql (or regenerate from a prod dump).
-- =============================================================================

SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_before
FROM general_ledger WHERE PIN=105 AND account=21120;
SELECT ROUND(SUM(credit)-SUM(debit),2) AS special_before
FROM general_ledger WHERE PIN=105 AND account=21110;

-- ##### PRECHECK #####
SELECT ma.old_members_acct, CONCAT(m.firstname,' ',m.lastname) mem,
       ROUND(ma.balance,2) bal, ROUND(IFNULL(st.amount,0),2) bb, st.customer_name,
       (SELECT ROUND(g.credit,2) FROM general_ledger g
         WHERE g.PIN=105 AND g.refferenceID=st.receipt AND g.account=21120 LIMIT 1) gl20
FROM members_account ma
JOIN members m ON m.member_id=ma.member_id
LEFT JOIN savings_transaction st
  ON st.account=ma.id AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105
WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.status=1
  AND ma.old_members_acct IN (
    'M-2024-12-00130','M-2024-12-00216','M-2024-12-00301',
    'M-2024-12-00302','M-2024-12-00349'
  )
ORDER BY ma.old_members_acct;

"""

footer = """
-- ##### VERIFY #####
SELECT ma.old_members_acct, CONCAT(m.firstname,' ',m.lastname) mem,
       ROUND(ma.balance,2) bal, ROUND(IFNULL(st.amount,0),2) bb, st.customer_name,
       (SELECT ROUND(g.credit,2) FROM general_ledger g
         WHERE g.PIN=105 AND g.refferenceID=st.receipt AND g.account=21120 LIMIT 1) gl20
FROM members_account ma
JOIN members m ON m.member_id=ma.member_id
LEFT JOIN savings_transaction st
  ON st.account=ma.id AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105
WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.status=1
  AND ma.old_members_acct IN (
    'M-2024-12-00130','M-2024-12-00216','M-2024-12-00301',
    'M-2024-12-00302','M-2024-12-00349'
  )
ORDER BY ma.old_members_acct;
-- Expect: 1355.80 / 252.00 / 547.54 / 2044.50 / 1784.58

SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_after
FROM general_ledger WHERE PIN=105 AND account=21120;
SELECT ROUND(SUM(credit)-SUM(debit),2) AS special_after
FROM general_ledger WHERE PIN=105 AND account=21110;
"""

body = "\n".join(emit_block(a) for a in TARGETS)
out = Path(r"C:\xampp\htdocs\tapstemco\tools\production_mso_followup_names_runbook.sql")
out.write_text(header + body + footer, encoding="utf-8")
print("wrote", out, out.stat().st_size)
