// Conversation client: Pusher-protocol WebSocket (Laravel Reverb) for "something new" signals, HTTP for all content.
(function () {
  'use strict';
  var root = document.getElementById('chat'); if (!root) return;
  var id = root.dataset.conversation, last = parseInt(root.dataset.last, 10) || 0;
  var log = document.getElementById('chat-log'), state = document.getElementById('chat-state'), form = document.getElementById('chat-form');
  var csrf = form.querySelector('input[name=_token]').value, live = false, socket = null, retry = 1000;
  log.scrollTop = log.scrollHeight;

  function uuid() { return (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); })); }
  function render(m) {
    if (log.querySelector('[data-id="' + m.id + '"]')) return;
    var pending = m.client_message_id && log.querySelector('[data-pending="' + m.client_message_id + '"]'); if (pending) pending.remove();
    var div = document.createElement('div'); div.className = 'chat-message' + (m.mine ? ' mine' : ''); div.dataset.id = m.id;
    var meta = document.createElement('small'); meta.textContent = m.sender + ' · ' + m.at + ' IST'; div.appendChild(meta);
    if (m.body) { var body = document.createElement('div'); body.className = 'prewrap';
      m.body.split(/(https:\/\/meet\.(?:google\.com|example\.test)\/[a-z0-9-]+)/).forEach(function (part, i) { // odd parts are meeting links
        if (i % 2 === 0) { body.appendChild(document.createTextNode(part)); return; }
        var link = document.createElement('a'); link.href = part; link.target = '_blank'; link.rel = 'noopener noreferrer'; link.textContent = part; body.appendChild(link);
      });
      div.appendChild(body); }
    if (m.file) { var a = document.createElement('a'); a.href = m.file.url; a.textContent = '📎 ' + m.file.name; div.appendChild(a); }
    log.appendChild(div); last = Math.max(last, m.id); log.scrollTop = log.scrollHeight;
  }
  var polling = false;
  function poll() {
    if (polling) return; polling = true;
    fetch('/messages/' + id + '/poll?after=' + last, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { if (r.status === 404) { state.textContent = 'You no longer have access to this conversation.'; throw new Error('gone'); } return r.json(); })
      .then(function (data) { data.messages.forEach(render); }).catch(function () {}).finally(function () { polling = false; });
  }
  var tick = 0; // fallback polling every 8 s; a slow safety poll every 32 s while the socket is live
  setInterval(function () { tick++; if (!live || tick % 4 === 0) poll(); }, 8000);

  var bodyInput = document.getElementById('chat-body');
  if (bodyInput) {
    bodyInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        form.requestSubmit ? form.requestSubmit() : form.submit();
      }
    });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var data = new FormData(form), key = data.get('client_message_id');
    if (!String(data.get('body') || '').trim() && !data.get('stored_file_id')) return;
    var pending = document.createElement('div'); pending.className = 'chat-message mine'; pending.dataset.pending = key;
    pending.textContent = (data.get('body') || '[attachment]') + ' — sending…'; log.appendChild(pending);
    var send = function (attempt) {
      fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw r; return r.json(); })
        .then(function (res) { render(res.message); })
        .catch(function (err) {
          // Same client_message_id on retry: the server stores the message once.
          if (attempt < 3 && !(err && err.status && err.status < 500)) { setTimeout(function () { send(attempt + 1); }, 1500 * attempt); return; }
          pending.classList.add('unsent'); pending.textContent = (data.get('body') || '[attachment]') + ' — not sent' + (err && err.status === 422 ? ' (check the attachment)' : '') + '. Press Send again to retry.';
        });
    };
    send(1);
    form.reset(); form.querySelector('input[name=client_message_id]').value = uuid();
  });

  if (!root.dataset.key) return;
  function connect() {
    var url = (root.dataset.scheme === 'https' ? 'wss' : 'ws') + '://' + root.dataset.host + ':' + root.dataset.port + '/app/' + root.dataset.key + '?protocol=7&client=js&version=8.4.0&flash=false';
    try { socket = new WebSocket(url); } catch (e) { state.textContent = 'Live updates unavailable; checking periodically.'; return; }
    socket.onmessage = function (event) {
      var msg = JSON.parse(event.data), data = typeof msg.data === 'string' ? JSON.parse(msg.data || '{}') : (msg.data || {});
      if (msg.event === 'pusher:connection_established') {
        var body = new URLSearchParams({ socket_id: data.socket_id, channel_name: 'private-conversation.' + id });
        fetch('/broadcasting/auth', { method: 'POST', body: body, headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) throw r; return r.json(); })
          .then(function (auth) { socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { auth: auth.auth, channel: 'private-conversation.' + id } })); })
          .catch(function () { state.textContent = 'Live updates were refused; checking periodically.'; });
      } else if (msg.event === 'pusher_internal:subscription_succeeded') {
        live = true; retry = 1000; state.textContent = 'Live updates connected.'; poll();
      } else if (msg.event === 'pusher:ping') {
        socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
      } else if (msg.event === 'message.posted') {
        poll();
      }
    };
    socket.onclose = function () { live = false; state.textContent = 'Live updates disconnected; checking periodically and reconnecting…'; setTimeout(connect, retry); retry = Math.min(retry * 2, 30000); };
    socket.onerror = function () { try { socket.close(); } catch (e) {} };
  }
  connect();
})();
