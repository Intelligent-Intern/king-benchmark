# King Benchmark

Local benchmarks for King's native web server, the Chirper database workload and JSON versus IIBIN encoding. The server runs from a separate King build selected with `KING_ROOT`.

| Measurement | Reproduction | Recorded results |
| --- | --- | --- |
| HTTP/2 and HTTP/3, scheduling, classical and hybrid handshakes | [Transport harness](tests/server-bench/README.md) | [Single-core comparison](docs/server-performance.md) |
| Chirper with MySQL and Laravel Rust | [Application harness](tests/server-bench/README.md#chirper-application-workload) | [Chirper comparison](docs/chirper-benchmark.md) |
| Encoding a 50-post page as JSON or IIBIN | [Encoding script](tests/iibin/compare.php) | [Ten paired samples](tests/iibin/result.csv) |

Run the encoding test with PHP matching the extension ABI and with the locked LSQUIC runtime selected:

```sh
taskset -c 8 php8.4 -n -d "extension=$KING_ROOT/extension/modules/king.so" tests/iibin/compare.php
```

The test validates a decoded IIBIN page against the synthetic JSON fixture before measuring. Its CSV columns are format, round, bytes and microseconds per encoding. The December 4 baseline was 12,240 bytes for JSON and 6,444 for IIBIN.

The planned PostgreSQL comparison uses the same content and load to compare binary libpq results encoded in King with IIBIN encoded by a PostgreSQL extension. Its performance remains unmeasured.

King-derived files retain their [upstream license](LICENSE.king).
