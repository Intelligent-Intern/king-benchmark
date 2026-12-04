"""Benchmark two native IIBIN encoders using one disposable local PostgreSQL cluster."""

import argparse
import concurrent.futures
import gzip
import itertools
import json
import os
import signal
import socket
import subprocess as sp
import tempfile
import time
from contextlib import ExitStack
from pathlib import Path

HERE = Path(__file__).resolve().parent
HZ = os.sysconf("SC_CLK_TCK")


def children(pid):
    descendants = [pid]
    for child in Path(f"/proc/{pid}/task/{pid}/children").read_text().split():
        descendants.extend(children(int(child)))
    return descendants


def cpu_seconds(pid):
    ticks = 0
    for p in children(pid):
        stat = Path(f"/proc/{p}/stat").read_text().rsplit(")", 1)[1].split()
        ticks += int(stat[11]) + int(stat[12])
    return ticks / HZ


def run(cmd, **kwargs):
    return sp.run(cmd, check=True, **kwargs)


def launch(stack, cmd, path, env):
    log = stack.enter_context(path.open("w"))
    proc = sp.Popen(cmd, stdout=log, stderr=sp.STDOUT, env=env, start_new_session=True)

    def stop():
        if proc.poll() is None:
            proc.terminate()
            try:
                proc.wait(8)
            except sp.TimeoutExpired:
                os.killpg(proc.pid, signal.SIGKILL)
                proc.wait()

    stack.callback(stop)
    return proc


def measure(a, out, env, server, db, port, fixture, count):
    cmd = [
        "taskset",
        "-c",
        a.clients,
        str(out / "client"),
        "-mode",
        "fast",
        "-proto",
        "h3",
        "-port",
        str(port),
        "-cert",
        str(out / "cert.pem"),
        "-workload",
        str(fixture),
        "-c",
        "8",
        "-n",
        str(count),
    ]

    def load():
        return json.loads(sp.check_output(cmd, env=dict(env, GOMAXPROCS="2")))

    app0, db0 = cpu_seconds(server.pid), cpu_seconds(db.pid)
    start = time.monotonic()
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
        futures = [pool.submit(load) for _ in range(4)]
        rows = [f.result() for f in futures]
    elapsed = time.monotonic() - start
    app, pg = cpu_seconds(server.pid) - app0, cpu_seconds(db.pid) - db0
    if any(r["OK"] != count or r["Errors"] or r["Timeouts"] for r in rows):
        raise ValueError(rows)
    return {
        "ok": count * 4,
        "seconds": elapsed,
        "rps": count * 4 / elapsed,
        "app_cpu_s": app,
        "db_cpu_s": pg,
        "clients": rows,
    }


def main(a):
    out = a.out.resolve()
    data = out / "data"
    if (out / "results.json").exists() or (data / "postmaster.pid").exists():
        raise ValueError("use a fresh benchmark output directory")
    king = Path(os.environ["KING_ROOT"]).resolve()
    bindir = a.pg_bin.resolve()
    with ExitStack() as stack:
        sock = stack.enter_context(tempfile.TemporaryDirectory(prefix="king-pg-"))
        env = dict(
            os.environ,
            PGHOST=sock,
            PGPORT="55437",
            PGDATABASE="postgres",
            PGUSER="bench_reader",
            LC_ALL="C",
        )
        admin = dict(env, PGUSER=a.admin)
        db = launch(
            stack,
            [
                "taskset",
                "-c",
                a.database,
                str(bindir / "postgres"),
                "-D",
                str(data),
                "-k",
                sock,
                "-p",
                "55437",
                "-c",
                "listen_addresses=",
                "-c",
                "unix_socket_permissions=0700",
            ],
            out / "postgres.log",
            env,
        )
        for _ in range(100):
            if db.poll() is not None:
                raise RuntimeError((out / "postgres.log").read_text()[-2500:])
            if (Path(sock) / ".s.PGSQL.55437").exists() and sp.run(
                ["pg_isready", "-q"], env=admin, check=False
            ).returncode == 0:
                break
            time.sleep(0.1)
        run(
            [
                "psql",
                "-X",
                "-v",
                "ON_ERROR_STOP=1",
                "-v",
                "encoder=" + str(out / "pg_chirper.so"),
                "-f",
                str(HERE / "setup.sql"),
            ],
            env=admin,
            stdout=sp.DEVNULL,
        )
        run(
            [
                "openssl",
                "req",
                "-new",
                "-x509",
                "-nodes",
                "-newkey",
                "ec",
                "-pkeyopt",
                "ec_paramgen_curve:prime256v1",
                "-days",
                "1",
                "-subj",
                "/CN=localhost",
                "-addext",
                "subjectAltName=DNS:localhost",
                "-keyout",
                str(out / "key.pem"),
                "-out",
                str(out / "cert.pem"),
            ],
            stderr=sp.DEVNULL,
        )
        stack.callback((out / "key.pem").unlink, missing_ok=True)
        ini = out / "php.ini"
        pdo_ini = f'extension="{a.pdo.resolve()}"\nextension="{a.pgsql.resolve()}"\n'
        ini.write_text(
            pdo_ini
            + f'extension="{king}/extension/modules/king.so"\nextension="{out}/king_chirper.so"\nking.cluster_workers=4\nking.tls_default_cert_file="{out}/cert.pem"\nking.tls_default_key_file="{out}/key.pem"\n'
        )
        servers = {}
        fixture = out / "wire.json"
        reference = out / "reference.json"
        reference.write_bytes(gzip.decompress((HERE / "chirper.json.gz").read_bytes()))
        with fixture.open("w") as encoded:
            run(
                [
                    a.php,
                    "-n",
                    "-d",
                    f"extension={king}/extension/modules/king.so",
                    str(HERE / "fixture.php"),
                    str(reference),
                ],
                env=env,
                stdout=encoded,
            )
        fixtures = {"king": fixture, "db": fixture, "pdo-json": reference}
        for mode, mode_fixture in fixtures.items():
            with socket.socket(type=socket.SOCK_DGRAM) as sockfd:
                sockfd.bind(("127.0.0.1", 0))
                port = sockfd.getsockname()[1]
            path = out / (mode + ".log")
            proc = launch(
                stack,
                [
                    "taskset",
                    "-c",
                    str(a.cpu),
                    a.php,
                    str(king / "bin/king-webserver"),
                    "127.0.0.1",
                    str(port),
                    "localhost",
                    str(HERE / "handler.php"),
                ],
                path,
                dict(env, PG_ENCODER=mode, PHPRC=str(ini), PHP_INI_SCAN_DIR=""),
            )
            servers[mode] = (proc, port)
            for _ in range(80):
                if "READY" in path.read_text():
                    break
                if proc.poll() is not None:
                    raise RuntimeError(path.read_text())
                time.sleep(0.1)
            manifest = json.loads(mode_fixture.read_text())
            manifest["Paths"] = list(manifest.get("BinaryBodies") or manifest["Bodies"])
            check = out / (mode + "-check.json")
            check.write_text(json.dumps(manifest))
            measure(a, out, env, proc, db, port, check, len(manifest["Paths"]))
        rows = []
        for budget, cores in [("separate", a.database), ("shared", str(a.cpu))]:
            for pid in children(db.pid):
                os.sched_setaffinity(pid, {int(c) for c in cores.split(",")})
            for mode, (proc, port) in servers.items():
                measure(a, out, env, proc, db, port, fixtures[mode], 500)
            for i in range(a.rounds):
                # Six permutations balance position and immediate predecessor.
                order = list(itertools.permutations(fixtures))[i % 6]
                for mode in order:
                    proc, port = servers[mode]
                    row = measure(a, out, env, proc, db, port, fixtures[mode], a.count)
                    rows.append(dict(mode=mode, budget=budget, round=i + 1, **row))
                    (out / "results.json").write_text(json.dumps(rows, indent=2) + "\n")
                    print(budget, i + 1, mode, round(row["rps"]), flush=True)


if __name__ == "__main__":
    import getpass

    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--out", type=Path, required=True)
    p.add_argument("--pdo", type=Path, required=True)
    p.add_argument("--pgsql", type=Path, required=True)
    p.add_argument("--pg-bin", type=Path, required=True)
    p.add_argument("--php", default="php8.4")
    p.add_argument("--admin", default=getpass.getuser())
    p.add_argument("--cpu", type=int, default=8)
    p.add_argument("--database", default="14,16,17,18")
    p.add_argument("--clients", default="2,4,6,12")
    p.add_argument("--rounds", type=int, default=6)
    p.add_argument("--count", type=int, default=10000)
    main(p.parse_args())
