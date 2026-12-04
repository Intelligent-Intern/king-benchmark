// Node 22 WebSocket clients exercise the browser-compatible JS IIBIN codec on loopback.
import {spawn} from "node:child_process";
import {once} from "node:events";
import net from "node:net";
import path from "node:path";
import {fileURLToPath, pathToFileURL} from "node:url";
import {createInterface} from "node:readline";

const {Schema} = await import(process.env.IIBIN_MODULE
    ? pathToFileURL(path.resolve(process.env.IIBIN_MODULE)).href : "@intelligentintern/iibin");
const schema = new Schema({seq: {id: 1, type: "uint32"}});
const count = Number(process.argv[2] ?? 1000);
const rounds = Number(process.argv[3] ?? 20);
if (!Number.isInteger(count) || count < 1 || !Number.isInteger(rounds) || rounds < 1) {
    throw Error("Expected positive peer and broadcast counts");
}
const probe = net.createServer();
probe.listen(0, "127.0.0.1");
await once(probe, "listening");
const port = probe.address().port;
await new Promise(resolve => probe.close(resolve));
const entry = fileURLToPath(new URL("fanout.php", import.meta.url));
const proc = spawn("taskset", ["-c", process.env.KING_CPU ?? "8", process.env.PHP ?? "php8.4",
    "-n", "-d", "display_errors=stderr", "-d", "memory_limit=" + (process.env.KING_PHP_MEMORY_LIMIT ?? "128M"),
    "-d", "extension=" + path.resolve(process.env.KING_MODULE),
    entry, String(port), String(count), String(rounds)], {stdio: ["ignore", "pipe", "inherit"]});
const sockets = [];
// stop() currently drains peer close handshakes in sequence. Budget for teardown.
const startedAt = performance.now();
const timer = setTimeout(() => proc.kill("SIGKILL"), 120000 + count * 150);
let delivered = 0;
let ready = false;
let result;
let failure;
function fail(error) {
    failure ??= error;
    proc.kill();
}
function connectOne() {
    return new Promise((resolve, reject) => {
        const ws = new WebSocket("ws://127.0.0.1:" + port + "/watch");
        sockets.push(ws);
        ws.binaryType = "arraybuffer";
        let last = 0;
        ws.onclose = () => { if (!last && proc.exitCode !== 0) reject(Error("Peer closed during setup")); };
        ws.onerror = () => { const error = Error("WebSocket error"); reject(error); fail(error); };
        ws.onopen = () => { ws.send(schema.encode({seq: 0})); resolve(); };
        ws.onmessage = event => {
            try {
                const {seq} = schema.decode(new Uint8Array(event.data));
                if (seq !== last + 1) throw Error("Sequence mismatch on client");
                last = seq;
                delivered++;
                if (last === rounds) ws.send(schema.encode({seq: last}));
            } catch (error) { fail(error); }
        };
    });
}
const exit = once(proc, "exit");
const reader = createInterface({input: proc.stdout});
try {
    for await (const line of reader) {
        if (line === "READY") {
            ready = true;
            for (let i = 0; i < count; i += 8) {
                await Promise.all(Array.from({length: Math.min(8, count - i)}, connectOne));
            }
        } else {
            result = JSON.parse(line);
            result.ack_report_ms_since_launch = performance.now() - startedAt;
            console.error(JSON.stringify(result));
        }
    }
    const [code, signal] = await exit;
    if (failure) throw failure;
    if (code !== 0 || !ready || !result || delivered !== count * rounds) {
        throw Error("Incomplete fan-out: deliveries=" + delivered + ", exit=" + (signal ?? code));
    }
    result.total_ms_with_shutdown = performance.now() - startedAt;
    console.log(JSON.stringify(result));
} finally {
    clearTimeout(timer);
    proc.kill();
    for (const ws of sockets) ws.close();
}
