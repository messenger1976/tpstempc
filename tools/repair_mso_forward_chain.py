# -*- coding: utf-8 -*-
"""Forward parked-owner twin chain from a seed OR.

Usage:
  python tools/repair_mso_forward_chain.py --seed M-2024-12-00094 --dry-run
  python tools/repair_mso_forward_chain.py --seed M-2024-12-00094 --apply
"""
from __future__ import print_function
import argparse
import importlib.util
from collections import defaultdict
from pathlib import Path


def load_mod():
    p = Path(__file__).with_name("repair_mso_sheet_c_blue_chains.py")
    spec = importlib.util.spec_from_file_location("chain", p)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--seed", required=True)
    ap.add_argument("--dry-run", action="store_true")
    ap.add_argument("--apply", action="store_true")
    ap.add_argument("--max-steps", type=int, default=80)
    args = ap.parse_args()
    if not args.apply:
        args.dry_run = True

    mod = load_mod()
    book, _ordered = mod.load_book()
    by_or = mod.load_accounts()
    amt_to_ors = defaultdict(list)
    for acct, (_name, amt) in book.items():
        amt_to_ors[round(amt, 2)].append(acct)

    chain = []
    cur = args.seed
    seen = set()
    for _ in range(args.max_steps):
        if cur in seen or cur not in book or cur not in by_or:
            break
        seen.add(cur)
        bname, bamt = book[cur]
        row = by_or[cur]
        if not mod.needs_fix(row, bname, bamt):
            print("STOP ok", cur, bname, bamt)
            break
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
            "%s %-24s %10.2f -> %10.2f next=%s"
            % (cur, row["member_name"], row["bb"], bamt, nxt)
        )
        if not nxt:
            break
        cur = nxt

    delta = round(sum(a["book_amt"] - a["bb"] for a in chain), 2)
    print("chain_len", len(chain), "sum_delta", delta)

    if args.apply and chain:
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
    elif args.dry_run:
        print("DRY RUN")


if __name__ == "__main__":
    main()
