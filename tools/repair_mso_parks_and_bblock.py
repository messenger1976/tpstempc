# -*- coding: utf-8 -*-
"""Post TAPSTEMCO park BB/GL (sheet amounts) + re-home B-block to full member_ids."""
from __future__ import print_function
import subprocess
import sys

MYSQL = r"C:\xampp\mysql\bin\mysql.exe"
DB = "tapstemco"
PIN = 105
APPLY = "--apply" in sys.argv


def q(sql):
    p = subprocess.run(
        [MYSQL, "-u", "root", DB, "-N", "-B", "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    if p.returncode != 0:
        raise RuntimeError(p.stderr or p.stdout)
    rows = []
    for line in p.stdout.splitlines():
        if line.strip():
            rows.append(line.split("\t"))
    return rows


def x(sql):
    p = subprocess.run(
        [MYSQL, "-u", "root", DB, "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    if p.returncode != 0:
        raise RuntimeError(p.stderr or p.stdout)
    return p.stdout


def esc(s):
    return str(s).replace("\\", "\\\\").replace("'", "''")


# Sheet A / yellow remaining parks (Cris Excel = 0 — no BB)
PARKS = [
    ("M-2024-12-00149", "CUIZON, DOLORES", 100.00),
    ("M-2024-12-00253", "MENDOZA, MA. LUCILLE", 100.00),
    ("M-2024-12-00369", "AUTENTICO, SHANE SHEIKA", 660.23),
]

# B-block: OR -> (full member_id, display name, book amt)
BBLOCK = [
    ("M-2024-12-00094", "2009-00223", "PRISCO  BAUTISTA", 3166.10),
    ("M-2024-12-00095", "2005-00165", "MARIETA  BERDERA", 200.00),
    ("M-2024-12-00096", "2020-00437", "MARCELITO  BESIRA", 1365.96),
    ("M-2024-12-00097", "1995-00043", "ELISEO  BETINOL", 643.30),
    ("M-2024-12-00098", "2014-00355", "SUE REGINE  APPLE MARIE  BON", 1275.93),
    ("M-2024-12-00099", "2014-00366", "REGINALDO  BOQUILA", 3160.66),
    ("M-2024-12-00100", "2012-00324", "EVANGELINA  BUDIONGAN", 2205.02),
    ("M-2024-12-00101", "2009-00248", "ELVIRA  BUNAOS", 10061.86),
    ("M-2024-12-00102", "1997-00064", "ARLENE  BUNO", 6733.72),
    ("M-2024-12-00103", "2019-00426", "MA. BELLA  BUNO", 1020.10),
    ("M-2024-12-00104", "2012-00284", "VIOLY  BUNO", 50.00),
    ("M-2024-12-00105", "1996-00053", "ROWENA  BUSANGILAN", 2660.10),
    ("M-2024-12-00106", "2001-00071", "HONORATO JR.  BUTAL", 2100.33),
    ("M-2024-12-00107", "2009-00236", "AGNES  BUYAN", 4113.25),
    ("M-2024-12-00108", "2001-00079", "FERNANDO  CABANES", 2468.99),
]


def ensure_bb_gl(account_id, member_id, name, amt, receipt_prefix):
    """Ensure BEGINNING BALANCE ST + 21120 GL exist at amt on account_id."""
    rows = q(
        "SELECT receipt FROM savings_transaction WHERE PIN=%s AND account=%s "
        "AND system_comment='BEGINNING BALANCE' LIMIT 1" % (PIN, account_id)
    )
    name_e = esc(name)
    mid_e = esc(member_id)
    amt_s = "%.2f" % amt
    if rows:
        rcpt = rows[0][0]
        x(
            "UPDATE savings_transaction SET amount=%s, customer_name='%s', previous_balance=0 "
            "WHERE PIN=%s AND receipt='%s' AND account=%s;"
            % (amt_s, name_e, PIN, esc(rcpt), account_id)
        )
        gl = q(
            "SELECT id FROM general_ledger WHERE PIN=%s AND account=21120 AND refferenceID='%s' LIMIT 1"
            % (PIN, esc(rcpt))
        )
        if gl:
            x(
                "UPDATE general_ledger SET credit=%s, member_id='%s', "
                "description='Savings Beginning Balance - %s (Account: %s, Receipt: %s)' "
                "WHERE PIN=%s AND account=21120 AND refferenceID='%s';"
                % (amt_s, mid_e, name_e, account_id, esc(rcpt), PIN, esc(rcpt))
            )
        else:
            x(
                "INSERT INTO general_ledger "
                "(entryid, refferenceID, journalID, date, account, description, credit, debit, "
                " linkto, fromtable, PID, member_id, customerid, supplierid, balance, "
                " account_type, sub_account_type, paid, invoiceid, LID, PIN) VALUES "
                "('BC%s','%s',8,'2024-12-31',21120,"
                "'Savings Beginning Balance - %s (Account: %s, Receipt: %s)',%s,0,"
                "'savings_transaction.receipt','savings_transaction',0,'%s','','',0,"
                "20000,21000,1,0,'',%s);"
                % (account_id, esc(rcpt), name_e, account_id, esc(rcpt), amt_s, mid_e, PIN)
            )
        return rcpt
    rcpt = "%s%s" % (receipt_prefix, account_id)
    x(
        "INSERT INTO savings_transaction "
        "(receipt, refno, account, account_cat, trans_type, paymethod, cheque_num, trans_date, "
        " amount, previous_balance, comment, system_comment, PID, customer_name, createdby, PIN) "
        "VALUES ('%s','',%s,2017,'CR','ADJUSTMENT','','2024-12-31 08:00:00',"
        "%s,0,'Balance - Beginning','BEGINNING BALANCE',0,'%s',6017,%s);"
        % (esc(rcpt), account_id, amt_s, name_e, PIN)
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
        % (account_id, esc(rcpt), name_e, account_id, esc(rcpt), amt_s, mid_e, PIN)
    )
    return rcpt


def fix_parks():
    print("=== PARKS ===")
    for acct, name, amt in PARKS:
        rows = q(
            "SELECT id FROM members_account WHERE PIN=%s AND member_id='1500-99998' "
            "AND account_cat=2017 AND old_members_acct='%s' LIMIT 1" % (PIN, acct)
        )
        if not rows:
            print("MISSING park", acct)
            continue
        aid = int(rows[0][0])
        print("park", acct, name, amt, "id", aid)
        if APPLY:
            ensure_bb_gl(aid, "1500-99998", name, amt, "TP")
            x(
                "UPDATE members_account SET balance=%.2f, status=1 "
                "WHERE id=%s AND member_id='1500-99998';" % (amt, aid)
            )


def fix_bblock():
    print("=== B-BLOCK ===")
    for acct, mid, name, amt in BBLOCK:
        rows = q(
            "SELECT id, status, member_id FROM members_account "
            "WHERE PIN=%s AND account_cat=2017 AND old_members_acct='%s' "
            "ORDER BY (member_id='%s') DESC, status DESC, id" % (PIN, acct, mid)
        )
        full = None
        truncs = []
        for r in rows:
            aid, st, m = int(r[0]), int(r[1]), r[2]
            if m == mid:
                full = aid
            elif "-" not in m or len(m) < 10:
                truncs.append(aid)
            elif m != mid:
                # other full duplicate same OR
                if m.count("-") >= 1 and m != mid:
                    truncs.append(aid)
        if full is None:
            print("NO full shell", acct, mid)
            continue
        print("bblock", acct, mid, amt, "full_id", full, "deactivate", truncs)
        if APPLY:
            # deactivate non-full actives for this OR
            x(
                "UPDATE members_account SET status=0 "
                "WHERE PIN=%s AND account_cat=2017 AND old_members_acct='%s' AND id<>%s;"
                % (PIN, acct, full)
            )
            # move any BB ST from other shells onto full (by rewriting account)
            others = q(
                "SELECT st.receipt, st.account FROM savings_transaction st "
                "JOIN members_account ma ON ma.id=st.account "
                "WHERE st.PIN=%s AND st.system_comment='BEGINNING BALANCE' "
                "AND ma.old_members_acct='%s' AND st.account<>%s"
                % (PIN, acct, full)
            )
            for o in others:
                rcpt, old_aid = o[0], int(o[1])
                # if full already has BB, delete orphan BB+GL on other; else move
                has = q(
                    "SELECT receipt FROM savings_transaction WHERE PIN=%s AND account=%s "
                    "AND system_comment='BEGINNING BALANCE' LIMIT 1" % (PIN, full)
                )
                if has:
                    x(
                        "DELETE FROM general_ledger WHERE PIN=%s AND account=21120 AND refferenceID='%s';"
                        % (PIN, esc(rcpt))
                    )
                    x(
                        "DELETE FROM savings_transaction WHERE PIN=%s AND receipt='%s';"
                        % (PIN, esc(rcpt))
                    )
                else:
                    x(
                        "UPDATE savings_transaction SET account=%s WHERE PIN=%s AND receipt='%s';"
                        % (full, PIN, esc(rcpt))
                    )
            ensure_bb_gl(full, mid, name, amt, "BB")
            x(
                "DELETE FROM savings_transaction WHERE PIN=%s AND account=%s "
                "AND system_comment<>'BEGINNING BALANCE';" % (PIN, full)
            )
            x(
                "UPDATE members_account SET balance=%.2f, status=1, member_id='%s' "
                "WHERE id=%s;" % (amt, esc(mid), full)
            )


def main():
    before = q(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=%s AND account=21120 AND date<='2024-12-31'" % PIN
    )[0][0]
    print("mso_before_asat", before)
    fix_parks()
    fix_bblock()
    if not APPLY:
        print("DRY RUN — pass --apply to execute")
        return
    after = q(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=%s AND account=21120 AND date<='2024-12-31'" % PIN
    )[0][0]
    special = q(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=%s AND account=21110" % PIN
    )[0][0]
    print("mso_after_asat", after)
    print("special", special)
    print("VERIFY parks:")
    for r in q(
        "SELECT ma.old_members_acct, ROUND(ma.balance,2), ROUND(IFNULL(st.amount,0),2), "
        "IFNULL(st.customer_name,''), "
        "(SELECT ROUND(g.credit,2) FROM general_ledger g WHERE g.PIN=105 AND g.refferenceID=st.receipt "
        " AND g.account=21120 LIMIT 1) "
        "FROM members_account ma "
        "LEFT JOIN savings_transaction st ON st.account=ma.id AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105 "
        "WHERE ma.PIN=105 AND ma.member_id='1500-99998' AND ma.old_members_acct IN "
        "('M-2024-12-00149','M-2024-12-00253','M-2024-12-00368','M-2024-12-00369') "
        "ORDER BY ma.old_members_acct"
    ):
        print(" ", r)
    print("VERIFY bblock sample:")
    for r in q(
        "SELECT ma.old_members_acct, ma.member_id, ma.status, ROUND(ma.balance,2), "
        "ROUND(IFNULL(st.amount,0),2), LEFT(IFNULL(st.customer_name,''),24) "
        "FROM members_account ma "
        "LEFT JOIN savings_transaction st ON st.account=ma.id AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105 "
        "WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.status=1 "
        "AND ma.old_members_acct BETWEEN 'M-2024-12-00094' AND 'M-2024-12-00108' "
        "ORDER BY ma.old_members_acct"
    ):
        print(" ", r)


if __name__ == "__main__":
    main()
