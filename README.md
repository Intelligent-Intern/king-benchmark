# King Benchmark

Local benchmarks for King's native web server, the Chirper database workload and JSON versus IIBIN encoding. The server runs from a separate King build selected with `KING_ROOT`.

[Benchmark-Ergebnisse, CPU-Budgets und Worker-Vergleich (Deutsch)](docs/benchmark-de.md)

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
