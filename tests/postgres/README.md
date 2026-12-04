# PostgreSQL and IIBIN over King HTTP/3

The workload replays the original Chirper mix of 80% pages and 20% detail requests. Each page contains 50 posts, author records, dates and pagination. The compressed reference is synthetic response data and the request sequence from the previous Laravel Rust comparison. King’s normal IIBIN encoder converts those same expected objects to binary before timing. Each client checks status and the exact expected bytes for the individual URL.

Three paths use the same schema and data:

- **pdo-json** uses the existing PHP Chirper handler, PDO PostgreSQL, a count plus a joined query for each list, nested PHP arrays and JSON.
- **king** uses a benchmark-specific PHP C extension in King's worker, a prepared libpq query with binary results, and a native encoder operating on the returned fields. The list includes its count in the same round trip.
- **db** calls a benchmark-specific PostgreSQL C function that executes the same joined query using a saved SPI plan. The identical C encoder builds one IIBIN message inside PostgreSQL. The worker receives one binary bytea value. No result or response cache is used.

The C modules encode the fixed Chirper schema and reject unsupported or oversized results. They are test adapters. Both modes retain the ordinary King worker IPC and encrypted QUIC transport. The database encoder copies to a PostgreSQL bytea, and libpq's result is copied into a PHP string. This is a reduced-copy experiment. It does not measure continuous zero-copy streaming or database writes.

## Run

Use a non-root user on Linux, a built King tree, the measured client toolchain, PHP 8.4 CLI and matching headers/modules, a C compiler, libpq development files, and PostgreSQL 16 binaries and matching server headers. Run from the repository root. The command creates a new local cluster, fresh keys and a private Unix socket. It loads the C function only in that cluster. An installed system database is unnecessary.

```bash
export KING_ROOT=/path/to/built/king
export KING_LSQUIC_LIBRARY=/path/to/locked/liblsquic.so
mkdir -p out
bench_out=$(mktemp -d "$PWD/out/postgres.XXXXXXXX")
cc -O3 -shared -fPIC -I"$(pg_config --includedir-server)" tests/postgres/pg_chirper.c -o "$bench_out/pg_chirper.so"
cc -O3 -shared -fPIC $(php-config8.4 --includes) -I"$(pg_config --includedir)" tests/postgres/king_chirper.c -lpq -o "$bench_out/king_chirper.so"
(cd client && GOTOOLCHAIN=go1.27.4 go build -mod=readonly -o "$bench_out/client" ./cmd/server-bench)
"$(pg_config --bindir)/initdb" --no-locale -E UTF8 -A trust -D "$bench_out/data"
php_ext=$(php-config8.4 --extension-dir)
python3 tests/postgres/run.py --out "$bench_out" --pg-bin "$(pg_config --bindir)" \
  --pdo "$php_ext/pdo.so" --pgsql "$php_ext/pdo_pgsql.so" \
  --cpu 8 --database 14,16,17,18 --clients 2,4,6,12
```

Choose CPU IDs for the machine. Each of six rounds covers all three variants. Ordering cycles through all six permutations. Four clients use one warm HTTP/3 connection each and up to eight outstanding requests per connection. Each timed run completes 40,000 verified requests. Wall time includes starting the clients, reading manifests, connection setup and eight warmups per client. Per-process p99 starts at individual request dispatch. CPU accounting samples the King process tree and the entire local PostgreSQL cluster before and after each run. Application and DB initially have separate CPU sets. The second pass pins the entire database and the application to the same logical CPU. The normal desktop and OS scheduler remain active. Raw samples are written to results.json.
