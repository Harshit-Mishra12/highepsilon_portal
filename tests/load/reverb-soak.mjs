// RT-01 / SEC-07: opens many real WebSocket connections to Reverb, subscribes them to a private conversation channel through
// the bearer-authorised /broadcasting/auth endpoint, posts messages through the REST API and measures how long each message
// takes to reach every socket. Nothing is mocked. Configure with environment variables (see usage below); tokens are never printed.
//
//   API_BASE=http://127.0.0.1:8092/api/v1  WS_HOST=127.0.0.1 WS_PORT=8085 REVERB_KEY=... TOKEN=<sanctum bearer of a conversation member>
//   CONVERSATION=<id> SOCKETS=100 MESSAGES=20 node reverb-soak.mjs
import WebSocket from 'ws';

const env = (k, d) => process.env[k] ?? d;
const API = env('API_BASE', 'http://127.0.0.1:8092/api/v1');
const HOST = env('WS_HOST', '127.0.0.1');
const PORT = env('WS_PORT', '8085');
const KEY = env('REVERB_KEY');
const TOKEN = env('TOKEN');
const CONV = env('CONVERSATION');
const SOCKETS = +env('SOCKETS', 50);
const MESSAGES = +env('MESSAGES', 20);
const TIMEOUT_MS = +env('TIMEOUT_MS', 8000);
if (!KEY || !TOKEN || !CONV) { console.error('Set REVERB_KEY, TOKEN and CONVERSATION.'); process.exit(2); }

const channel = `private-conversation.${CONV}`;
const authHeaders = { Authorization: `Bearer ${TOKEN}`, Accept: 'application/json' };
const sentAt = new Map(); // message id -> ms
let current = null; // send time of the message currently being posted
const latencies = []; // every (socket, message) delivery
const received = new Map(); // message id -> count of sockets that got it
let subscribed = 0, authFailures = 0, errors = 0;

function open(i) {
  return new Promise((resolve) => {
    const ws = new WebSocket(`ws://${HOST}:${PORT}/app/${KEY}?protocol=7&client=soak&version=1`);
    ws.on('error', () => { errors++; resolve(null); });
    ws.on('message', async (raw) => {
      const m = JSON.parse(raw);
      if (m.event === 'pusher:ping') return ws.send(JSON.stringify({ event: 'pusher:pong', data: {} })); // Reverb drops sockets that ignore its pings
      if (m.event === 'pusher:connection_established') {
        const socket_id = JSON.parse(m.data).socket_id;
        const r = await fetch(`${API}/broadcasting/auth`, { method: 'POST', headers: { ...authHeaders, 'Content-Type': 'application/json' }, body: JSON.stringify({ socket_id, channel_name: channel }) });
        const text = await r.text();
        let auth; try { auth = JSON.parse(text).auth; } catch { /* not JSON */ }
        if (!r.ok || !auth) { if (authFailures++ === 0) console.error(`channel auth refused: HTTP ${r.status} ${text.slice(0, 120)}`); return resolve(null); }
        ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { auth, channel } }));
      } else if (m.event === 'pusher_internal:subscription_succeeded') {
        subscribed++; resolve(ws);
      } else if (m.event === 'message.posted') {
        const id = JSON.parse(m.data).message;
        if (!sentAt.has(id) && current !== null) sentAt.set(id, current); // the first socket to see a new message id fixes its send time
        const t0 = sentAt.get(id);
        if (t0) { latencies.push(performance.now() - t0); received.set(id, (received.get(id) ?? 0) + 1); }
      }
    });
  });
}

const pct = (a, p) => a.length ? a.slice().sort((x, y) => x - y)[Math.min(a.length - 1, Math.floor(a.length * p))] : NaN;
const started = performance.now();
const sockets = (await Promise.all(Array.from({ length: SOCKETS }, (_, i) => open(i)))).filter(Boolean);
const connectMs = performance.now() - started;
console.log(`sockets subscribed: ${sockets.length}/${SOCKETS} in ${connectMs.toFixed(0)} ms (auth failures ${authFailures}, socket errors ${errors})`);

let sendErrors = 0, sent = 0;
const postMs = [];
for (let i = 0; i < MESSAGES; i++) {
  current = performance.now();
  const r = await fetch(`${API}/messages/${CONV}`, { method: 'POST', headers: { ...authHeaders, 'Content-Type': 'application/json' }, body: JSON.stringify({ body: `soak ${Date.now()} #${i}`, client_message_id: crypto.randomUUID() }) });
  postMs.push(performance.now() - current);
  if (!r.ok) { sendErrors++; continue; }
  sent++;
  await new Promise((r) => setTimeout(r, 150));
}
const deadline = performance.now() + TIMEOUT_MS;
const expected = () => sent * sockets.length;
while (latencies.length < expected() && performance.now() < deadline) await new Promise((r) => setTimeout(r, 50));
sockets.forEach((s) => s.close());

const missed = expected() - latencies.length;
console.log(`messages sent: ${sent} (send errors ${sendErrors}); deliveries expected ${expected()}, received ${latencies.length}, missed ${missed}`);
console.log(`POST /messages ms  p50 ${pct(postMs, 0.5).toFixed(0)}  max ${Math.max(...postMs).toFixed(0)}  (the request itself, which includes the server publishing to Reverb)`);
console.log(`send-to-socket latency ms p50 ${pct(latencies, 0.5).toFixed(0)}  p95 ${pct(latencies, 0.95).toFixed(0)}  p99 ${pct(latencies, 0.99).toFixed(0)}  max ${Math.max(...latencies).toFixed(0)}`);
process.exit(missed === 0 && authFailures === 0 && sockets.length === SOCKETS ? 0 : 1);
