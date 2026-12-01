# -*- coding: utf-8 -*-
"""
Repair sheet-C blue rows (and forward twin chains) on local MSO.

Blue targets (book Source):
  M-2024-12-00076 AVENIDO, MA. SHEILA      955.66
  M-2024-12-00285 PADA, NEIL              1352.20
  M-2024-12-00205 GURREA, MA. JESUSA      2385.84
  M-2024-12-00317 RUIZ, MA. LOURDES       5542.65
  M-2024-12-00345 TORREON, REALYN         6960.21

Usage:
  python tools/repair_mso_sheet_c_blue_chains.py --dry-run
  python tools/repair_mso_sheet_c_blue_chains.py --apply
  python tools/repair_mso_sheet_c_blue_chains.py --write-sql tools/repair_mso_sheet_c_blue_chains.sql
"""
from __future__ import print_function
import argparse
import os
import re
import subprocess
import sys

try:
    import openpyxl
except ImportError:
    sys.exit("openpyxl required")

RECON = r"C:\Users\Admin\Downloads\Saving_Account_List_2024-MSO-Recon.xlsx"
MYSQL = r"C:\xampp\mysql\bin\mysql.exe"
DB = "tapstemco"
PIN = 105

BLUE_ORS = [
    "M-2024-12-00076",
    "M-2024-12-00205",
    "M-2024-12-00285",
    "M-2024-12-00317",
    "M-2024-12-00345",
    # Follow-up names from sheet C wrong-Person rows (still twin-shifted)
    "M-2024-12-00130",  # CASTRO, GUNDILINA 1355.80
    "M-2024-12-00216",  # JANDAYAN, ROSEMARIE 252.00
    "M-2024-12-00302",  # POLESTICO, JIM JUHN 2044.50
    "M-2024-12-00349",  # TORRES, ROGENLITA 1784.58
]


def mysql_query(sql):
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


def mysql_exec(sql):
    p = subprocess.run(
        [MYSQL, "-u", "root", DB, "-e", sql],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    if p.returncode != 0:
        raise RuntimeError(p.stderr or p.stdout)
    return p.stdout


def esc(s):
    return str(s).replace("\\", "\\\\").replace("'", "''")


def norm(s):
    return re.sub(r"\s+", " ", (s or "").upper().replace(",", "").strip())


def load_book():
    wb = openpyxl.load_workbook(RECON, data_only=True)
    ws = wb["Source"]
    book = {}
    ordered = []
    for r in range(10, ws.max_row + 1):
        acct = str(ws.cell(r, 11).value or "").strip()
        name = str(ws.cell(r, 3).value or "").strip()
        amt = ws.cell(r, 7).value
        if not acct.startswith("M-2024-12-"):
            continue
        try:
            amt_f = round(float(amt or 0), 2)
        except Exception:
            continue
        if amt_f <= 0:
            continue
        book[acct] = (name, amt_f)
        ordered.append(acct)
    return book, ordered


def load_accounts():
    rows = mysql_query(
        """
SELECT ma.id, ma.old_members_acct, ma.member_id, ma.status,
       CONCAT(TRIM(m.firstname),'  ',TRIM(m.lastname)),
       ROUND(ma.balance,2),
       IFNULL(st.receipt,''), ROUND(IFNULL(st.amount,0),2), IFNULL(st.customer_name,''),
       (SELECT ROUND(gl.credit,2) FROM general_ledger gl
         WHERE gl.PIN=105 AND gl.refferenceID=st.receipt AND gl.account=21120 LIMIT 1)
FROM members_account ma
JOIN members m ON m.member_id=ma.member_id
LEFT JOIN savings_transaction st
  ON st.account=ma.id AND st.system_comment='BEGINNING BALANCE' AND st.PIN=105
WHERE ma.PIN=105 AND ma.account_cat=2017 AND ma.old_members_acct LIKE 'M-2024-12-%%'
ORDER BY ma.old_members_acct, ma.status DESC, ma.id
"""
    )
    by_or = {}
    for p in rows:
        acct = p[1]
        row = {
            "id": int(p[0]),
            "acct": acct,
            "member_id": p[2],
            "status": int(p[3]),
            "member_name": p[4],
            "bal": float(p[5] or 0),
            "receipt": None if p[6] in ("", "NULL") else p[6],
            "bb": float(p[7] or 0),
            "cn": p[8] or "",
            "gl": None if p[9] in ("", "NULL") else float(p[9]),
        }
        # Prefer active with BB
        cur = by_or.get(acct)
        if cur is None:
            by_or[acct] = row
        elif cur["status"] != 1 and row["status"] == 1:
            by_or[acct] = row
        elif cur["receipt"] is None and row["receipt"]:
            by_or[acct] = row
    return by_or


def needs_fix(row, bname, bamt):
    if not row:
        return True
    if abs(row["bb"] - bamt) > 0.02:
        return True
    if row["gl"] is None or abs(row["gl"] - bamt) > 0.02:
        return True
    if abs(row["bal"] - bamt) > 0.02:
        return True
    # name soft check: book lastname present
    last = bname.split(",")[0].strip().upper() if "," in bname else ""
    blob = (row["cn"] + " " + row["member_name"]).upper()
    if last and last not in blob:
        return True
    return False


def collect_actions(book, ordered, by_or):
    """From each blue OR, walk forward only while BB == next OR's book amount
    (classic twin shift). Always include the blue start if it needs a fix.
    Skip TAPSTEMCO tracing ORs 00368/00369.
    """
    skip = {"M-2024-12-00368", "M-2024-12-00369"}
    or_index = {a: i for i, a in enumerate(ordered)}
    targets = {}
    for start in BLUE_ORS:
        if start not in or_index:
            print("WARN missing book OR", start)
            continue
        i = or_index[start]
        steps = 0
        prev_twin = False
        while i < len(ordered) and steps < 40:
            acct = ordered[i]
            if acct in skip:
                break
            bname, bamt = book[acct]
            row = by_or.get(acct)
            if not row:
                print("WARN no account for", acct, bname, bamt)
                break

            next_amt = None
            if i + 1 < len(ordered) and ordered[i + 1] not in skip:
                next_amt = book[ordered[i + 1]][1]

            is_blue_start = acct == start
            twin = (
                next_amt is not None
                and abs(row["bb"] - next_amt) < 0.02
                and abs(row["bb"] - bamt) > 0.02
            )
            wrong = needs_fix(row, bname, bamt)

            include = False
            stop_after = False
            if is_blue_start and wrong:
                include = True
            elif twin:
                include = True
            elif prev_twin and wrong:
                # Landing account for the amount parked on the last twin row.
                include = True
                stop_after = True
            else:
                break

            if include:
                targets[acct] = {
                    "id": row["id"],
                    "acct": acct,
                    "member_id": row["member_id"],
                    "member_name": row["member_name"],
                    "book_name": bname,
                    "book_amt": bamt,
                    "receipt": row["receipt"],
                    "bb": row["bb"],
                    "gl": row["gl"],
                    "cn": row["cn"],
                }
                # If landing holds a third-party book amount, park it on that OR too.
                if stop_after and row["bb"] > 0.02 and abs(row["bb"] - bamt) > 0.02:
                    foreign = round(row["bb"], 2)
                    for oth, (oname, oamt) in book.items():
                        if oth in skip or oth in targets:
                            continue
                        if abs(oamt - foreign) > 0.02:
                            continue
                        orow = by_or.get(oth)
                        if not orow or not needs_fix(orow, oname, oamt):
                            continue
                        targets[oth] = {
                            "id": orow["id"],
                            "acct": oth,
                            "member_id": orow["member_id"],
                            "member_name": orow["member_name"],
                            "book_name": oname,
                            "book_amt": oamt,
                            "receipt": orow["receipt"],
                            "bb": orow["bb"],
                            "gl": orow["gl"],
                            "cn": orow["cn"],
                        }
                        print("  + foreign park", foreign, "->", oth, oname)
                        break
            if stop_after:
                break
            prev_twin = twin
            i += 1
            steps += 1
    return [targets[k] for k in sorted(targets.keys())]


def sql_for(a):
    stmts = []
    mid = esc(a["member_name"])
    amt = "%.2f" % a["book_amt"]
    aid = a["id"]
    member_id = esc(a["member_id"])
    acct = esc(a["acct"])
    if a["receipt"]:
        rcpt = esc(a["receipt"])
        stmts.append(
            "UPDATE savings_transaction SET amount=%s, customer_name='%s', previous_balance=0 "
            "WHERE PIN=%s AND receipt='%s' AND account=%s;"
            % (amt, mid, PIN, rcpt, aid)
        )
        if a["gl"] is not None:
            stmts.append(
                "UPDATE general_ledger SET credit=%s, member_id='%s', "
                "description='Savings Beginning Balance - %s (Account: %s, Receipt: %s)' "
                "WHERE PIN=%s AND account=21120 AND refferenceID='%s';"
                % (amt, member_id, mid, aid, rcpt, PIN, rcpt)
            )
        else:
            stmts.append(
                "INSERT INTO general_ledger "
                "(entryid, refferenceID, journalID, date, account, description, credit, debit, linkto, fromtable, "
                " PID, member_id, customerid, supplierid, balance, account_type, sub_account_type, paid, invoiceid, LID, PIN) "
                "SELECT CONCAT('BC', %s), '%s', 8, '2024-12-31', 21120, "
                "'Savings Beginning Balance - %s (Account: %s, Receipt: %s)', %s, 0, "
                "'savings_transaction.receipt', 'savings_transaction', "
                "0, '%s', '', '', 0, 20000, 21000, 1, 0, '', %s "
                "FROM DUAL WHERE NOT EXISTS ("
                " SELECT 1 FROM general_ledger g WHERE g.PIN=%s AND g.account=21120 AND g.refferenceID='%s');"
                % (aid, rcpt, mid, aid, rcpt, amt, member_id, PIN, PIN, rcpt)
            )
    else:
        new_rcpt = "BC%s" % aid
        stmts.append(
            "INSERT INTO savings_transaction "
            "(receipt, refno, account, account_cat, trans_type, paymethod, cheque_num, trans_date, "
            " amount, previous_balance, comment, system_comment, PID, customer_name, createdby, PIN) "
            "SELECT '%s', '', %s, 2017, 'CR', 'ADJUSTMENT', '', '2024-12-31 08:00:00', "
            " %s, 0, 'Balance - Beginning', 'BEGINNING BALANCE', 0, '%s', 6017, %s "
            "FROM DUAL WHERE NOT EXISTS ("
            " SELECT 1 FROM savings_transaction s WHERE s.PIN=%s AND s.account=%s AND s.system_comment='BEGINNING BALANCE');"
            % (new_rcpt, aid, amt, mid, PIN, PIN, aid)
        )
        stmts.append(
            "INSERT INTO general_ledger "
            "(entryid, refferenceID, journalID, date, account, description, credit, debit, linkto, fromtable, "
            " PID, member_id, customerid, supplierid, balance, account_type, sub_account_type, paid, invoiceid, LID, PIN) "
            "SELECT CONCAT('BC', %s), '%s', 8, '2024-12-31', 21120, "
            "'Savings Beginning Balance - %s (Account: %s, Receipt: %s)', %s, 0, "
            "'savings_transaction.receipt', 'savings_transaction', "
            "0, '%s', '', '', 0, 20000, 21000, 1, 0, '', %s "
            "FROM DUAL WHERE NOT EXISTS ("
            " SELECT 1 FROM general_ledger g WHERE g.PIN=%s AND g.account=21120 AND g.refferenceID='%s');"
            % (aid, new_rcpt, mid, aid, new_rcpt, amt, member_id, PIN, PIN, new_rcpt)
        )
    stmts.append(
        "DELETE FROM savings_transaction WHERE PIN=%s AND account=%s AND system_comment<>'BEGINNING BALANCE';"
        % (PIN, aid)
    )
    stmts.append(
        "UPDATE members_account SET balance=%s, status=1 WHERE id=%s AND member_id='%s' AND old_members_acct='%s';"
        % (amt, aid, member_id, acct)
    )
    return stmts


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--dry-run", action="store_true")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--write-sql", default="")
    args = ap.parse_args()
    if not args.dry_run and not args.apply and not args.write_sql:
        args.dry_run = True

    book, ordered = load_book()
    by_or = load_accounts()
    actions = collect_actions(book, ordered, by_or)
    print("blue starts", len(BLUE_ORS))
    print("actions", len(actions))
    for a in actions:
        print(
            "FIX", a["acct"], a["member_name"],
            "bb", a["bb"], "->", a["book_amt"],
            "cn", a["cn"][:30], "receipt", a["receipt"]
        )

    all_sql = [
        "-- Sheet C blue twin-chain repair (PIN 105 / 21120)",
        "SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_before FROM general_ledger WHERE PIN=105 AND account=21120;",
    ]
    for a in actions:
        all_sql.append(
            "-- %s %s %.2f" % (a["acct"], a["member_name"], a["book_amt"])
        )
        all_sql.extend(sql_for(a))
    all_sql.append(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_after FROM general_ledger WHERE PIN=105 AND account=21120;"
    )
    all_sql.append(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) AS special_after FROM general_ledger WHERE PIN=105 AND account=21110;"
    )

    sql_text = "\n".join(all_sql) + "\n"
    if args.write_sql:
        with open(args.write_sql, "w", encoding="utf-8") as f:
            f.write(sql_text)
        print("wrote", args.write_sql)

    if args.apply:
        # run in chunks to avoid huge CLI
        mysql_exec(
            "SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_before FROM general_ledger WHERE PIN=105 AND account=21120;"
        )
        for a in actions:
            for stmt in sql_for(a):
                mysql_exec(stmt)
            print("applied", a["acct"], a["book_amt"])
        print(mysql_exec(
            "SELECT ROUND(SUM(credit)-SUM(debit),2) AS mso_after FROM general_ledger WHERE PIN=105 AND account=21120;"
            "SELECT ROUND(SUM(credit)-SUM(debit),2) AS special_after FROM general_ledger WHERE PIN=105 AND account=21110;"
        ))
        # verify blues
        for acct in BLUE_ORS:
            row = load_accounts().get(acct)
            bname, bamt = book[acct]
            print(
                "VERIFY", acct, bamt,
                "bal", row["bal"] if row else None,
                "bb", row["bb"] if row else None,
                "cn", (row["cn"] if row else "")[:40],
                "ok", (not needs_fix(row, bname, bamt)) if row else False,
            )


if __name__ == "__main__":
    main()
