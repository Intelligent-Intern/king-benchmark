"""Measure two King builds under alternating load on one application CPU."""
import argparse
import getpass
import gzip
import hashlib
import json
import os
import socket
import subprocess
import time
from contextlib import ExitStack
from pathlib import Path

from run import HERE, launch, measure, start_database


def start_server(stack, args, out, env, king, name, module):
    ini = out / f"{name}.ini"
    ini.write_text(
        f'extension="{module.resolve()}"\nextension="{out}/king_chirper.so"\n'
        f'king.cluster_workers=4\nking.tls_default_cert_file="{out}/cert.pem"\n'
        f'king.tls_default_key_file="{out}/key.pem"\n'
    )
    with socket.socket(type=socket.SOCK_DGRAM) as probe:
        probe.bind(("127.0.0.1", 0))
        port = probe.getsockname()[1]
    log = out / f"{name}.log"
    proc = launch(stack, ["taskset", "-c", args.cpu, args.php,
                          str(king / "bin/king-webserver"), "127.0.0.1", str(port),
                          "localhost", str(HERE / "worker_ab.php")], log,
                  dict(env, PHPRC=str(ini), PHP_INI_SCAN_DIR="", PG_ENCODER="db"))
    for _ in range(100):
        if "READY" in log.read_text():
            return proc, port
        if proc.poll() is not None:
            break
        time.sleep(0.1)
    raise RuntimeError(log.read_text())


def main(args):
    out = args.out.resolve()
    result = out / "results.json"
    if result.exists() or (out / "data/postmaster.pid").exists():
        raise ValueError("use a fresh output directory with an initialized private cluster")
    if args.rounds < 2 or args.rounds % 2:
        raise ValueError("choose a positive even number of rounds for paired testing")
    king = Path(os.environ["KING_ROOT"]).resolve()
    reference = out / "reference.json"
    reference.write_bytes(gzip.decompress((HERE / "chirper.json.gz").read_bytes()))
    fixtures = {name: out / f"{name}.json" for name in ("small", "large", "database")}
    for name, body in (("small", "K" * 64), ("large", "L" * 16384)):
        route = "/" + name
        fixtures[name].write_text(json.dumps({"Paths": [route], "Bodies": {route: body}}))
    with fixtures["database"].open("w") as wire:
        subprocess.run([args.php, "-n", "-d", f"extension={args.baseline.resolve()}",
                        str(HERE / "fixture.php"), str(reference)], stdout=wire, check=True)
    records = {"sha256": {}, "rows": []}
    with ExitStack() as stack:
        db, env = start_database(stack, args, out)
        servers = {}
        for name, module in (("baseline", args.baseline), ("candidate", args.candidate)):
            records["sha256"][name] = hashlib.sha256(module.read_bytes()).hexdigest()
            servers[name] = start_server(stack, args, out, env, king, name, module)
            server, port = servers[name]
            for fixture in fixtures.values():
                measure(args, out, env, server, db, port, fixture, 500)
        names = list(fixtures)
        for i in range(args.rounds):
            for case in names[i % len(names):] + names[:i % len(names)]:
                order = list(servers)
                if i % 2:
                    order.reverse()
                for build in order:
                    server, port = servers[build]
                    count = {"small": 12000, "large": 4000, "database": 6000}[case]
                    row = measure(args, out, env, server, db, port, fixtures[case], count)
                    records["rows"].append(dict(round=i+1, case=case, build=build, **row))
                    result.write_text(json.dumps(records, indent=2) + "\n")
                    print(i+1, case, build, round(row["rps"]), flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ("baseline", "candidate", "out", "pg-bin"):
        parser.add_argument("--" + name, type=Path, required=True)
    parser.add_argument("--php", default="php8.4")
    parser.add_argument("--admin", default=getpass.getuser())
    parser.add_argument("--cpu", default="8")
    parser.add_argument("--database", default="14,16,17,18")
    parser.add_argument("--clients", default="2,4,6,12")
    parser.add_argument("--rounds", default=12, type=int)
    main(parser.parse_args())
