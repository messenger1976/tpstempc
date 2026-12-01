# -*- coding: utf-8 -*-
"""
Bring MSO as-at 21120 to 864,416.28:
  1) Delete duplicate 21120 BB GL parked on Special accounts (+ matching ST)
  2) Delete inactive-M orphan BB GL (+ ST) already replaced on active full shells
  3) Delete Gina Tan 727.31 on Tampos twin (sheet A green should-delete)
  4) Insert missing book BBs on 7 active ORs with balance but no positive BB
"""
from __future__ import print_function
import subprocess
import sys

MYSQL = r"C:\xampp\mysql\bin\mysql.exe"
PIN = 105
APPLY = "--apply" in sys.argv
TARGET = 864416.28

MISSING = [
    ("M-2024-12-00057", "2001-00081", "MA. NAITA  AUXTERO", 6944.54),
    ("M-2024-12-00073", "2012-00288", "HERMINIGILDA  AVENIDO", 3623.81),
    ("M-2024-12-00092", "2014-00352", "MARCELA  BAUTISTA", 400.00),
    ("M-2024-12-00202", "2004-00159", "SEVERINA  GERALI", 843.74),
    ("M-2024-12-00282", "1992-00021", "CALIXTA  OROYAN", 5123.33),
    ("M-2024-12-00314", "2005-00184", "LILIA  ROSALES", 2592.31),
    ("M-2024-12-00342", "2012-00290", "AILEEN  TORREJOS", 1854.65),
]


def q(sql):
    p = subprocess.run(
        [MYSQL, "-u", "root", "tapstemco", "-N", "-B", "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    if p.returncode != 0:
        raise RuntimeError(p.stderr or p.stdout)
    return [ln.split("\t") for ln in p.stdout.splitlines() if ln.strip()]


def x(sql):
    p = subprocess.run(
        [MYSQL, "-u", "root", "tapstemco", "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    if p.returncode != 0:
        raise RuntimeError(p.stderr or p.stdout)


def esc(s):
    return str(s).replace("\\", "\\\\").replace("'", "''")


def mso():
    return float(
        q(
            "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
            "WHERE PIN=%s AND account=21120 AND date<='2024-12-31'" % PIN
        )[0][0]
    )


def special_receipts():
    rows = q(
        """
SELECT g.refferenceID, ROUND(g.credit,2)
FROM general_ledger g
JOIN savings_transaction st ON st.PIN=105 AND st.receipt=g.refferenceID
  AND st.system_comment='BEGINNING BALANCE'
JOIN members_account ma ON ma.id=st.account
WHERE g.PIN=105 AND g.account=21120 AND g.date<='2024-12-31'
  AND g.description LIKE 'Savings Beginning Balance%%'
  AND ma.account_cat=2016
"""
    )
    return [(r[0], float(r[1])) for r in rows]


def inactive_m_receipts():
    rows = q(
        """
SELECT g.refferenceID, ROUND(g.credit,2), ma.old_members_acct
FROM general_ledger g
JOIN savings_transaction st ON st.PIN=105 AND st.receipt=g.refferenceID
  AND st.system_comment='BEGINNING BALANCE'
JOIN members_account ma ON ma.id=st.account
WHERE g.PIN=105 AND g.account=21120 AND g.date<='2024-12-31'
  AND g.description LIKE 'Savings Beginning Balance%%'
  AND ma.account_cat=2017 AND ma.status=0
"""
    )
    return [(r[0], float(r[1]), r[2]) for r in rows]


def delete_bb(receipt):
    x(
        "DELETE FROM general_ledger WHERE PIN=%s AND account=21120 AND refferenceID='%s';"
        % (PIN, esc(receipt))
    )
    x(
        "DELETE FROM savings_transaction WHERE PIN=%s AND receipt='%s';"
        % (PIN, esc(receipt))
    )


def insert_missing(acct, mid, name, amt):
    rows = q(
        "SELECT id FROM members_account WHERE PIN=%s AND account_cat=2017 AND status=1 "
        "AND old_members_acct='%s' AND member_id='%s' LIMIT 1" % (PIN, acct, mid)
    )
    if not rows:
        # fallback any active for OR
        rows = q(
            "SELECT id FROM members_account WHERE PIN=%s AND account_cat=2017 AND status=1 "
            "AND old_members_acct='%s' LIMIT 1" % (PIN, acct)
        )
    if not rows:
        print("SKIP no account", acct)
        return
    aid = int(rows[0][0])
    # remove zero-amount fake BBs
    x(
        "DELETE st FROM savings_transaction st "
        "WHERE st.PIN=%s AND st.account=%s AND st.system_comment='BEGINNING BALANCE' AND st.amount<0.01"
        % (PIN, aid)
    )
    exists = q(
        "SELECT receipt FROM savings_transaction WHERE PIN=%s AND account=%s "
        "AND system_comment='BEGINNING BALANCE' AND amount>0.01 LIMIT 1" % (PIN, aid)
    )
    if exists:
        print("SKIP already has BB", acct, exists[0][0])
        return
    rcpt = "BM%s" % aid
    name_e = esc(name)
    mid_e = esc(mid)
    amt_s = "%.2f" % amt
    x(
        "INSERT INTO savings_transaction "
        "(receipt, refno, account, account_cat, trans_type, paymethod, cheque_num, trans_date, "
        " amount, previous_balance, comment, system_comment, PID, customer_name, createdby, PIN) "
        "VALUES ('%s','',%s,2017,'CR','ADJUSTMENT','','2024-12-31 08:00:00',"
        "%s,0,'Balance - Beginning','BEGINNING BALANCE',0,'%s',6017,%s);"
        % (rcpt, aid, amt_s, name_e, PIN)
    )
    x(
        "INSERT INTO general_ledger "
        "(entryid, refferenceID, journalID, date, account, description, credit, debit, "
        " linkto, fromtable, PID, member_id, customerid, supplierid, balance, "
        " account_type, sub_account_type, paid, invoiceid, LID, PIN) VALUES "
        "('BC%s','%s',8,'2024-12-31',21120,"
        "'Savings Beginning Balance - %s (Account: %s, Receipt: %s)',%s,0,"
        "'savings_transaction.receipt','savings_transaction',0,'%s','','',0,"
        "20000,21000,1,0,'',%s);"
        % (aid, rcpt, name_e, aid, rcpt, amt_s, mid_e, PIN)
    )
    x(
        "UPDATE members_account SET balance=%s WHERE id=%s AND member_id='%s';"
        % (amt_s, aid, mid_e)
    )
    print("INSERTED", acct, amt_s, rcpt)


def main():
    before = mso()
    print("mso_before", before, "target", TARGET, "gap", round(before - TARGET, 2))

    specs = special_receipts()
    inacts = inactive_m_receipts()
    print("special_dups", len(specs), round(sum(x[1] for x in specs), 2))
    for s in specs:
        print("  SPEC", s)
    print("inactive_m", len(inacts), round(sum(x[1] for x in inacts), 2))
    for s in inacts:
        print("  INACT", s)
    print("gina_tan", "4NPI5WO90001", 727.31)
    print("missing_sum", round(sum(x[3] for x in MISSING), 2))

    expected = round(
        before
        - sum(x[1] for x in specs)
        - sum(x[1] for x in inacts)
        - 727.31
        + sum(x[3] for x in MISSING),
        2,
    )
    print("expected_after", expected)

    if not APPLY:
        print("DRY RUN — pass --apply")
        return

    for rcpt, _amt in specs:
        delete_bb(rcpt)
        print("deleted_special", rcpt)
    for rcpt, _amt, _or in inacts:
        delete_bb(rcpt)
        print("deleted_inactive", rcpt)
    # Gina Tan / Tampos green
    delete_bb("4NPI5WO90001")
    print("deleted_gina_tan 4NPI5WO90001")
    # deactivate empty twin acct 429 if exists
    x(
        "UPDATE members_account SET status=0, balance=0 "
        "WHERE PIN=105 AND id=429 AND member_id='2010-00261' AND old_members_acct='M-2024-12-00336';"
    )

    for acct, mid, name, amt in MISSING:
        insert_missing(acct, mid, name, amt)

    # cleanup zero-amount BB leftovers on active accounts
    zeros = q(
        """
SELECT st.receipt FROM savings_transaction st
JOIN members_account ma ON ma.id=st.account
WHERE st.PIN=105 AND st.system_comment='BEGINNING BALANCE' AND st.amount<0.01
  AND ma.account_cat=2017
"""
    )
    for z in zeros:
        delete_bb(z[0])
        print("deleted_zero_bb", z[0])

    after = mso()
    special = float(
        q(
            "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger WHERE PIN=%s AND account=21110"
            % PIN
        )[0][0]
    )
    print("mso_after", after)
    print("special", special)
    print("vs_target", round(after - TARGET, 2))


if __name__ == "__main__":
    main()
