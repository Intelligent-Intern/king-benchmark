"""Report validated medians for the six balanced Chirper rounds."""

import argparse
import json
from pathlib import Path
from statistics import median


def summarize(path):
    rows = json.loads(path.read_text())
    if len(rows) != 36:
        raise ValueError(f"expected 36 samples, found {len(rows)}")
    for budget in ("separate", "shared"):
        print(f"\n### {budget.capitalize()} CPU budget\n")
        print(
            "| Encoder | Successful req/s, median | Min–max | p99 ms¹ | King CPU µs/req | DB CPU µs/req | Combined CPU µs/req |"
        )
        print("|---|---:|---:|---:|---:|---:|---:|")
        for mode in ("pdo-json", "king", "db"):
            group = [r for r in rows if r["budget"] == budget and r["mode"] == mode]
            if sorted(r["round"] for r in group) != list(range(1, 7)):
                raise ValueError(f"incomplete group: {budget} {mode}")
            for row in group:
                if len(row["clients"]) != 4 or any(
                    c["Errors"] or c["Timeouts"] for c in row["clients"]
                ):
                    raise ValueError(f"failed benchmark: {row}")
                if (
                    sum(c["OK"] for c in row["clients"]) != row["ok"]
                    or row["ok"] != 40000
                ):
                    raise ValueError("incomplete response count")
            total = sum(r["ok"] for r in group)
            app = 1e6 * sum(r["app_cpu_s"] for r in group) / total
            pg = 1e6 * sum(r["db_cpu_s"] for r in group) / total
            rates = [r["rps"] for r in group]
            p99 = median(max(c["P99ms"] for c in r["clients"]) for r in group)
            print(
                f"| {mode} | {median(rates):,.0f} | {min(rates):,.0f}–{max(rates):,.0f} | {p99:.2f} | {app:.1f} | {pg:.1f} | {app + pg:.1f} |"
            )


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("samples", type=Path)
    summarize(parser.parse_args().samples)
