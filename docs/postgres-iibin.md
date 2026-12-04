# PostgreSQL and IIBIN, 4 December 2026

With one application core and a separately pinned database, the PostgreSQL C encoder served **20,490 HTTP/3 requests/s**. Encoding binary libpq rows in a King worker served **19,425/s**, and the existing PDO/JSON handler on PostgreSQL served **6,820/s**. Across the 36 measured samples every one of the 1,440,000 responses matched the reference for its URL.

The extra gain attributable to moving the same encoder and joined query into PostgreSQL was **5.5%** with separate CPU sets and **3.8%** with one shared logical CPU. In the shared-core case the PostgreSQL encoder used **4.5%** less combined application and DB CPU per correct response. The larger gain over PDO/JSON also includes batching the count into the list query, prepared statement reuse, a fixed-schema encoder, smaller responses and avoiding per-row PHP arrays.

## Workload and accounting

The local Linux machine used an Intel Core i9-13900HX, PostgreSQL 16.15, PHP 8.4.28 and the King native-PQC feature build. The persistent HTTP/3 listener and four PHP workers shared logical CPU 8. PostgreSQL used CPUs 14, 16, 17 and 18 in the first block and CPU 8 in the second. Four load clients used CPUs 2, 4, 6 and 12. All variants used loopback QUIC v1, TLS 1.3, X25519, verified ECDSA identity and Unix sockets to the private PostgreSQL instance.

Each round issued 40,000 requests over four warm HTTP/3 connections with eight concurrent streams each. Each mode was tested against all 103 paths before timing. The clients then replayed the same sequence of 80% pages and 20% details, verifying all bytes. A first-page response occupied 12,240 bytes as JSON and 6,444 as IIBIN. The dataset was the original 200 posts and ten authors. Database pages were warm, with no application response cache. Rates include client startup and connection setup. Six rounds cover every ordering of the three variants within each block.

### Separate CPU budget

| Encoder | Successful req/s, median | Min–max | p99 ms¹ | King CPU µs/req | DB CPU µs/req | Combined CPU µs/req |
|---|---:|---:|---:|---:|---:|---:|
| pdo-json | 6,820 | 6,436–6,963 | 7.36 | 132.2 | 231.8 | 364.1 |
| king | 19,425 | 15,262–20,256 | 3.34 | 45.5 | 114.5 | 160.0 |
| db | 20,490 | 17,104–22,022 | 4.40 | 38.6 | 118.4 | 157.0 |

### Shared CPU budget

| Encoder | Successful req/s, median | Min–max | p99 ms¹ | King CPU µs/req | DB CPU µs/req | Combined CPU µs/req |
|---|---:|---:|---:|---:|---:|---:|
| pdo-json | 3,158 | 3,007–3,205 | 12.43 | 154.1 | 163.6 | 317.7 |
| king | 7,727 | 7,089–7,829 | 6.32 | 50.9 | 79.5 | 130.4 |
| db | 8,021 | 7,785–8,132 | 5.77 | 43.0 | 81.5 | 124.5 |

¹ Median across the six rounds of the slowest client's p99 in that round. CPU is process-tree time divided by successful responses, aggregated over all six rounds. Kernel time charged outside those trees and load generator CPU are excluded.

The native paths share an encoder specialized to this schema. The PostgreSQL variant retrieves tuples within SPI and returns a single bytea through binary libpq. Both still copy data and use ordinary King worker IPC and encrypted QUIC. The numbers cover fully materialized bounded responses, rather than a production streaming or generic PostgreSQL binding. The two CPU budgets were measured in sequence on a running desktop. Large datasets, cold reads, WAN conditions and writes require their own measurements.

[Reproduction](../tests/postgres/README.md) · [Raw samples](../tests/server-bench/results/2026-12-04-postgres.json) · [Earlier MySQL and Laravel Rust comparison](chirper-benchmark.md).

[Follow-up paired worker IPC experiment](benchmark-de.md#was-spart-die-direkte-übergabe-der-worker-antwort) on the same host.
