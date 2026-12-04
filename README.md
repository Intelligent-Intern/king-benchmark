# King Benchmark

Benchmarks for the [King PHP extension](https://github.com/Intelligent-Intern/king), its native web server, the Chirper database workload and JSON versus IIBIN encoding. The server runs from a separate King build selected with `KING_ROOT`.

[Benchmark-Ergebnisse, CPU-Budgets und Worker-Vergleich (Deutsch)](docs/benchmark-de.md)

## Chirper throughput with PostgreSQL and IIBIN

On 4 December 2026, the King development build served the Laravel Rust Chirper workload on an Intel Core i9-13900HX with PHP 8.4.19 and PostgreSQL 16.15. Four HTTP/3 connections carried up to eight concurrent requests each. Of the requests, 80% returned 50 posts with their authors and 20% returned one post. Every request queried the database.

| Encoding path | King and PostgreSQL share one logical CPU | One logical CPU for King, four for PostgreSQL |
| --- | ---: | ---: |
| PDO with JSON | 2,991 req/s | 6,266 req/s |
| Binary database rows, IIBIN encoded in King | 7,356 req/s | 17,184 req/s |
| IIBIN encoded in the Chirper PostgreSQL extension | **7,494 req/s** | **18,470 req/s** |

Each cell is the median of six 40,000-request samples. All 1,440,000 responses matched the reference bytes for their URL, with zero timeouts. For database-side IIBIN, throughput ranged from 7,273 to 7,929 req/s on the shared CPU and from 17,149 to 19,814 req/s with separate CPUs. The [PostgreSQL C extension](tests/postgres/pg_chirper.c) is a benchmark adapter for this schema. The [build instructions](tests/postgres/README.md#run) and [SQL registration](tests/postgres/setup.sql) are included.

With the original plaintext HTTP/1.1 `wrk` profile (32 connections, connection close, three 12-second samples), King with PostgreSQL/IIBIN served **5,003 req/s** on one application CPU and separate database CPUs. All 181,202 timed responses passed validation. The earlier Laravel Rust run with MySQL/JSON reached **4,234 req/s** under the same connection policy. The database, queries and wire encoding differ between these stacks.

[HTTP/3 raw samples](tests/server-bench/results/2026-12-04-chirper-postgres-h3.json) · [HTTP/1.1 raw samples](tests/server-bench/results/2026-12-04-chirper-postgres-wrk.json) · [PostgreSQL test setup](tests/postgres/README.md) · [Laravel Rust reference](docs/chirper-benchmark.md).

## Live demo: motorway traffic control

Watch vehicles respond to lane closures and queues on a shared simulation. King streams IIBIN updates to browser viewers over WebSocket. [Demo source and setup](demo/motorway/README.md) · [Open the live motorway](https://benchmark.debugteam.de/) · [Watch the walkthrough on YouTube](https://youtu.be/E2VtDT7-oh8).

[![Watch PHP used as a backend for traffic jam control](https://i.ytimg.com/vi/E2VtDT7-oh8/hqdefault.jpg)](https://youtu.be/E2VtDT7-oh8)

## Benchmark suite

| Measurement | Reproduction | Recorded results |
| --- | --- | --- |
| Concurrent IIBIN WebSocket subscribers on one server process | [WebSocket harness and measurements](tests/websocket/README.md) | [Fan-out samples](tests/server-bench/results/2026-12-04-ws.json) |
| Slow-consumer latency and PostgreSQL cursor replay | [Load driver](tests/websocket/run-slow-readers.sh) | [20.000 WebSockets mit langsamen Lesern und Bucket-Watch-Replay](docs/websocket-slow-readers.md) |
| HTTP/2 and HTTP/3, scheduling, classical and hybrid handshakes | [Transport harness](tests/server-bench/README.md) | [Single-core comparison](docs/server-performance.md) |
| Chirper with MySQL and Laravel Rust | [Application harness](tests/server-bench/README.md#chirper-application-workload) | [Chirper comparison](docs/chirper-benchmark.md) |
| Encoding a 50-post page as JSON or IIBIN | [Encoding script](tests/iibin/compare.php) | [Ten paired samples](tests/iibin/result.csv) |

Run the encoding test with PHP matching the extension ABI and with the locked LSQUIC runtime selected:

```sh
taskset -c 8 php8.4 -n -d "extension=$KING_ROOT/extension/modules/king.so" tests/iibin/compare.php
```

The test validates a decoded IIBIN page against the synthetic JSON fixture before measuring. Its CSV columns are format, round, bytes and microseconds per encoding. The December 4 baseline was 12,240 bytes for JSON and 6,444 for IIBIN.

The [PostgreSQL benchmark](tests/postgres/README.md) compares PDO/JSON, native binary libpq with IIBIN encoding in King, and a PostgreSQL C encoder on the same Chirper data. It measures both separate application and database CPU budgets and a shared single-core budget. [Measurements and limitations](docs/postgres-iibin.md).

King-derived files retain their [upstream license](LICENSE.king).
