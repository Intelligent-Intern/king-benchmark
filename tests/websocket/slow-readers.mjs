// Linux loopback only. Slow readers stop TCP reads, while other clients keep consuming.
import {spawn} from "node:child_process";
import {once} from "node:events";
import {readFileSync} from "node:fs";
import net from "node:net";
import path from "node:path";
import {createInterface} from "node:readline";
import {fileURLToPath, pathToFileURL} from "node:url";
import {createRequire} from "node:module";
const require = createRequire(import.meta.url);
const WebSocket = require(path.resolve(process.env.WS_MODULE));
const {Schema} = await import(pathToFileURL(path.resolve(process.env.IIBIN_MODULE)));
const schema = new Schema({seq:{id:1,type:"uint32"},body:{id:2,type:"bytes"}});
const [count, slowPercent, rounds=16, periodMs=100, pauseMs=1200] = process.argv.slice(2).map(Number);
if (!(Number.isInteger(count) && count > 0 && count <= 20000 && [0,1].includes(slowPercent)
      && Number.isInteger(rounds) && rounds >= 4 && rounds <= 64 && periodMs >= 10 && pauseMs > 0 && pauseMs <= 15000)) throw Error("Invalid profile");
const expected = Buffer.from("abcdefgh".repeat(1024));
const received = new Float64Array(count * rounds);
const isSlow = i => slowPercent === 1 && i % 100 === 0;
const clients = [];
const probe = net.createServer().listen(0, "127.0.0.1");
await once(probe, "listening");
const port = probe.address().port;
await new Promise(resolve => probe.close(resolve));
const entry = fileURLToPath(new URL("slow-readers.php", import.meta.url));
const proc = spawn("taskset", ["-c", process.env.KING_CPU ?? "8", "php8.4", "-n",
    "-d", "display_errors=stderr", "-d", "memory_limit=512M", "-d", "extension=" + path.resolve(process.env.KING_MODULE),
    entry, String(port), String(count), String(rounds), String(periodMs)], {stdio:["ignore","pipe","inherit"]});
const exit = once(proc, "exit");
const timeout = setTimeout(() => proc.kill("SIGKILL"), 150000);
const clock = () => Number(process.hrtime.bigint());
let report, failure, deliveries=0, pauses=0, maxClientLagMs=0;
let lastTimer = clock();
const heartbeat = setInterval(() => {
    const now = clock();
    maxClientLagMs = Math.max(maxClientLagMs, (now-lastTimer)/1e6-50);
    lastTimer = now;
}, 50);
function fail(error) { failure ??= error; proc.kill(); }
function connect(i) {
    return new Promise((resolve,reject) => {
        const ws = new WebSocket("ws://127.0.0.1:"+port+"/watch", {perMessageDeflate:false});
        clients.push(ws);
        let seq = -1;
        ws.once("open", resolve);
        ws.on("error", err => {reject(err); fail(err);});
        ws.on("close", () => {if (seq !== rounds) fail(Error("Premature disconnect at " + seq));});
        ws.on("message", (data,binary) => {
            try {
                const arrival = clock();
                const update = schema.decode(data);
                if (!binary || update.seq !== ++seq) throw Error("Sequence mismatch on client " + i);
                if (seq > 0) {
                    const bytes = update.body;
                    if (!bytes || !Buffer.from(bytes.buffer,bytes.byteOffset,bytes.byteLength).equals(expected))
                        throw Error("Body mismatch on client " + i);
                    received[i * rounds + seq - 1] = arrival;
                    deliveries++;
                }
                if (seq === rounds) ws.send(schema.encode({seq}));
                else if (isSlow(i) && (seq === 0 || seq === Math.floor(rounds/2))) {
                    ws.pause();
                    pauses++;
                    setTimeout(() => {if (ws.readyState === WebSocket.OPEN) ws.resume();}, pauseMs);
                }
            } catch (error) {fail(error);}
        });
    });
}
function quantiles(values) {
    if (!values.length) return null;
    values.sort((a,b) => a-b);
    const q = p => +(values[Math.ceil(values.length*p)-1]).toFixed(2);
    return {p50:q(.5), p99:q(.99), max:q(1)};
}
try {
    for await (const line of createInterface({input: proc.stdout})) {
        if (line === "READY") {
            for (let i=0; i<count; i+=16)
                await Promise.all(Array.from({length:Math.min(16,count-i)}, (_,j) => connect(i+j)));
        } else report = JSON.parse(line);
    }
    const [code,signal] = await exit;
    if (failure) throw failure;
    if (code !== 0 || !report || report.acks !== count || deliveries !== count*rounds)
        throw Error("Incomplete: exit=" + (signal ?? code) + ", delivered=" + deliveries);
    const slowPeers = Array.from({length:count}, (_,i) => isSlow(i)).filter(Boolean).length;
    if (pauses !== 2*slowPeers) throw Error("Reader pause count mismatch");
    const groups = [{planned:[],actual:[]},{planned:[],actual:[]}];
    for (let i=0; i<count; i++) {
        const group = groups[Number(isSlow(i))];
        for (let r=0; r<rounds; r++) {
            const t = received[i*rounds+r];
            if (t < report.start_ns[r]) throw Error("incompatible host monotonic clocks");
            group.planned.push((t-report.origin_ns-r*periodMs*1e6)/1e6);
            group.actual.push((t-report.start_ns[r])/1e6);
        }
    }
    const delays = groups.map(g => ({from_schedule_ms:quantiles(g.planned),from_send_ms:quantiles(g.actual)}));
    console.log(JSON.stringify({count,slowPeers,pauses,pauseMs,rounds,periodMs,body_bytes:expected.length,
        deliveries,acks:report.acks,fast:delays[0],slow:delays[1],peak_rss_kib:report.peak_rss_kib,
        max_client_event_loop_lag_ms:+maxClientLagMs.toFixed(2),
        send_duration_ms:report.end_ns.map((n,i) => +((n-report.start_ns[i])/1e6).toFixed(2)),
        tcp_wmem:readFileSync("/proc/sys/net/ipv4/tcp_wmem","utf8").trim(),
        tcp_rmem:readFileSync("/proc/sys/net/ipv4/tcp_rmem","utf8").trim()}));
} finally {
    clearInterval(heartbeat); clearTimeout(timeout); proc.kill();
    for (const ws of clients) ws.terminate();
}
