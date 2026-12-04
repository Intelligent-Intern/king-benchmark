# Motorway control

Open <https://benchmark.debugteam.de/> to watch the shared simulation. The [control desk](https://benchmark.debugteam.de/control) requires HTTP Basic authentication as `operator`. The operator password is provisioned outside Git. For a count-controlled fleet, enter the desired number and click **Set vehicle count**, or change the target by 25 in one click. To control inflow by density instead, move the density slider and apply settings. All arriving vehicles start at the upstream end. A reduced fleet exits via the downstream boundary or ramp. A target takes time to reach, especially at high density.

The normal simulation pace is 8×. Suspending a view closes that browser's stream only. The CX23 keeps stepping even with no viewers. New viewers receive a complete authoritative IIBIN frame on the next broadcast, nominally every 200 ms. The local service saves the simulation, identifiers, detector accumulation, clearance timer and sequence on graceful shutdown and every ten seconds. An unclean shutdown can roll back up to one checkpoint interval. Time spent with the service stopped does not advance traffic.

## Road and signs

There are three eastbound lanes over 4,000 m, an exit at 1,400 m and a single controllable lane restriction at 3,400 m. The operator can close the left, middle or right lane, or reopen all lanes. Cars try to merge into a safe gap. The work zone also slows through traffic. Trucks and cars are represented by a single vehicle class. This is a simulation, not a road-safety system.

Loops A, B and C report a five-simulation-second window of speed, crossings and occupancy. For queue estimation, virtual 50 m detector zones each report how many slow vehicles they cover. Three or more vehicles below 30 km/h qualify a zone. Only continuous occupied zones measured upstream from the bottleneck count. At 1,500 m the upstream sign directs approaching drivers to Exit 14. They merge toward the exit if space permits. The diverted counter increments at the end of the ramp. The sign clears after 60 simulated seconds continuously below 1,000 m. Disabling detectors holds the last routing decision and invalidates the available readings.

## Transport and operations

The dedicated CX23 in Falkenstein runs King's native HTTPS listener (HTTP/1.1 and HTTP/2 over TCP, HTTP/3 over QUIC), the local King WebSocket publisher, and King's HTTP-01 listener for automatic certificate renewal. No other HTTP server runs on the host. The demo-specific [King patch](deploy/king-wss.patch) applies to the native-pqc worktree's TCP listener. An explicitly configured `KING_WS_LOOPBACK_PORT` allows a TLS-protected HTTP/1.1 WebSocket upgrade on `/stream` for the configured authority and browser origin. The King listener reconstructs the handshake to the loopback King publisher, and its nonblocking poll loop transfers the frame bytes through bounded buffers. The optional ingress retains King's current 64 simultaneous TCP-peer cap; the earlier 1,000-subscriber loopback test measures a different path. The patch has not been merged or released.

The operator endpoint uses Laravel's HTTP kernel, protected session cookies and CSRF validation. WebSockets carry read-only state. The stream and web workers run under a dedicated service account. The deployment units, TLS configuration and certificate renewal hook are under `deploy/`. The DNS A record points to the host IPv4 address. The public controller and viewer use the same domain and HTTPS/WSS port 443.

## Prepare a checkout

Run these commands from this directory to install Laravel and the browser codec.

```bash
mkdir -p bootstrap/cache storage/{app,logs,framework/{views,sessions,cache/data}}
composer install --no-dev
codec_dir=$(mktemp -d)
npm pack @intelligentintern/iibin@2.0.0-alpha.2 --pack-destination "$codec_dir"
tar -xOf "$codec_dir/intelligentintern-iibin-2.0.0-alpha.2.tgz" package/dist/index.js > public/iibin.js
```

Set the Laravel `APP_KEY` and `TRAFFIC_OPERATOR_PASSWORD` in the operator-managed web service environment.

## Verification

Run `php tests/simulation.php` on PHP 8.4. The tests cover the diversion threshold and hysteresis, detector outages, queue formation and clearance, actual movement through the exit, conservation of vehicles, raising and lowering the target fleet, all three lane closures and exact continuation from a checkpoint. Production smoke checks included two independent encrypted browser connections, selecting 250 vehicles, applying ±25, rush hour, diversion, clearing, pause and reconnect, and narrow-screen layout. The running simulation was migrated using a snapshot of the old wire state to preserve vehicles and time. Subsequent checkpoints retain full internal state.
