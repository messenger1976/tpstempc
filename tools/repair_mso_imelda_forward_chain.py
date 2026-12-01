# -*- coding: utf-8 -*-
"""Dry-run / apply forward parked-owner twin chain from Imelda 00351."""
from __future__ import print_function
import importlib.util
import sys
from collections import defaultdict
from pathlib import Path

APPLY = "--apply" in sys.argv

p = Path(__file__).with_name("repair_mso_sheet_c_blue_chains.py")
spec = importlib.util.spec_from_file_location("chain", p)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)

book, ordered = mod.load_book()
by_or = mod.load_accounts()
amt_to_ors = defaultdict(list)
for acct, (name, amt) in book.items():
    amt_to_ors[round(amt, 2)].append(acct)

chain = []
cur = "M-2024-12-00351"
seen = set()
for _ in range(80):
    if cur in seen or cur not in book or cur not in by_or:
        break
    seen.add(cur)
    bname, bamt = book[cur]
    row = by_or[cur]
    if not mod.needs_fix(row, bname, bamt):
        print("STOP ok", cur, bname, bamt)
        break
    d = round(bamt - row["bb"], 2)
    action = {
        "id": row["id"],
        "acct": cur,
        "member_id": row["member_id"],
        "member_name": row["member_name"],
        "book_name": bname,
        "book_amt": bamt,
        "receipt": row["receipt"],
        "bb": row["bb"],
        "gl": row["gl"],
        "cn": row["cn"],
    }
    chain.append(action)
    owners = [o for o in amt_to_ors.get(round(row["bb"], 2), []) if o != cur]
    nxt = None
    for o in owners:
        if o in seen:
            continue
        oname, oamt = book[o]
        orow = by_or.get(o)
        if orow and mod.needs_fix(orow, oname, oamt):
            nxt = o
            break
    if not nxt:
        for o in owners:
            if o not in seen:
                nxt = o
                break
    print(
        "%s %-22s %10.2f -> %10.2f (%+.2f) next=%s"
        % (cur, row["member_name"], row["bb"], bamt, d, nxt)
    )
    if not nxt:
        break
    cur = nxt

delta = round(sum(a["book_amt"] - a["bb"] for a in chain), 2)
print("---")
print("chain_len", len(chain))
print("sum_delta", delta)
print("mso_asat 852910.63 ->", round(852910.63 + delta, 2))

if APPLY:
    print("APPLYING...")
    before = mod.mysql_query(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=105 AND account=21120 AND date<='2024-12-31'"
    )[0][0]
    print("mso_before_asat", before)
    for a in chain:
        for stmt in mod.sql_for(a):
            mod.mysql_exec(stmt)
        print("applied", a["acct"], a["book_amt"])
    after = mod.mysql_query(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=105 AND account=21120 AND date<='2024-12-31'"
    )[0][0]
    special = mod.mysql_query(
        "SELECT ROUND(SUM(credit)-SUM(debit),2) FROM general_ledger "
        "WHERE PIN=105 AND account=21110"
    )[0][0]
    print("mso_after_asat", after)
    print("special", special)
    # verify first links
    by2 = mod.load_accounts()
    for acct in [
        "M-2024-12-00351",
        "M-2024-12-00029",
        "M-2024-12-00352",
        "M-2024-12-00030",
        "M-2024-12-00350",
        "M-2024-12-00028",
    ]:
        row = by2.get(acct)
        bname, bamt = book[acct]
        ok = row and not mod.needs_fix(row, bname, bamt)
        print(
            "VERIFY",
            acct,
            "bb",
            row["bb"] if row else None,
            "book",
            bamt,
            "ok",
            ok,
            "cn",
            (row["cn"] if row else "")[:28],
        )
else:
    print("DRY RUN — pass --apply to execute")
