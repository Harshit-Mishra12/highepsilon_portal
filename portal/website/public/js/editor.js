// HighEpsilon draft editor: progressive enhancement over a plain textarea, plus browser speech dictation.
(function () {
  'use strict';
  var form = document.getElementById('draft-form');
  if (!form) return;
  var editor = document.getElementById('editor');
  var source = document.getElementById('body-source');
  var toolbar = document.querySelector('.editor-toolbar');
  if (editor && source) {
    editor.hidden = false; toolbar.hidden = false; source.hidden = true;
    var sync = function () { source.value = editor.innerHTML; };
    editor.addEventListener('input', sync);
    form.addEventListener('submit', sync);
    toolbar.addEventListener('click', function (e) {
      var button = e.target.closest('button'); if (!button) return;
      editor.focus();
      if (button.dataset.cmd) document.execCommand(button.dataset.cmd, false, null);
      if (button.dataset.block) document.execCommand('formatBlock', false, button.dataset.block);
      sync();
    });
  }
  // Unsaved-change guard: never silently lose typed text.
  var dirty = false;
  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('submit', function () { dirty = false; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  // ---- Dictation (Web Speech API with capability detection) ----
  var panel = document.getElementById('dictation');
  if (!panel) return;
  panel.hidden = false;
  var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  var support = document.getElementById('dictation-support');
  var start = document.getElementById('dictation-start');
  var stop = document.getElementById('dictation-stop');
  var state = document.getElementById('dictation-state');
  var text = document.getElementById('dictation-text');
  var insert = document.getElementById('dictation-insert');
  var lang = document.getElementById('dictation-lang');
  var consent = document.getElementById('dictation-consent');
  var token = form.querySelector('input[name=_token]');
  function report(outcome) {
    if (!token) return;
    var body = new FormData(); body.append('outcome', outcome); body.append('language', lang.value); body.append('mode', lang.selectedOptions[0].dataset.mode === 'hinglish' ? 'hinglish' : 'normal');
    try { fetch('/dictation/report', { method: 'POST', body: body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token.value }, credentials: 'same-origin' }).catch(function () {}); } catch (e) {}
  }
  if (consent) {
    consent.checked = sessionStorage.getItem('dictation-consent') === '1';
    consent.addEventListener('change', function () { sessionStorage.setItem('dictation-consent', consent.checked ? '1' : '0'); start.disabled = !consent.checked || !Recognition; });
  }
  var lastTarget = editor || form.querySelector('[data-dictation-target]');
  form.addEventListener('focusin', function (e) { if (e.target.matches('[data-dictation-target]')) lastTarget = e.target; });
  if (editor) editor.addEventListener('focus', function () { lastTarget = editor; });

  insert.addEventListener('click', function () {
    var value = text.value.trim(); if (!value || !lastTarget) return;
    if (lastTarget === editor) {
      editor.focus();
      document.execCommand('insertText', false, (editor.textContent.trim() ? ' ' : '') + value);
      source.value = editor.innerHTML;
    } else {
      lastTarget.value = (lastTarget.value ? lastTarget.value + ' ' : '') + value;
    }
    dirty = true; text.value = ''; state.textContent = 'Inserted. Review before saving.'; report('inserted');
  });

  if (!Recognition) {
    support.textContent = 'This browser does not provide speech recognition. Type in the transcript box or the draft directly.';
    start.disabled = true; report('unsupported'); return;
  }
  support.textContent = 'Speech recognition is available in this browser. Results depend on the browser speech service, language and network.';
  var recognition = null, finalText = '';
  if (consent) start.disabled = !consent.checked;
  start.addEventListener('click', function () {
    if (consent && !consent.checked) { state.textContent = 'Tick the box above to allow speech recognition first.'; return; }
    recognition = new Recognition();
    recognition.lang = lang.value; recognition.continuous = true; recognition.interimResults = true;
    finalText = text.value ? text.value + ' ' : '';
    recognition.onstart = function () { report('started'); state.textContent = 'Listening…'; start.disabled = true; stop.disabled = false; };
    recognition.onresult = function (event) {
      var interim = '';
      for (var i = event.resultIndex; i < event.results.length; i++) {
        if (event.results[i].isFinal) finalText += event.results[i][0].transcript + ' ';
        else interim += event.results[i][0].transcript;
      }
      text.value = (finalText + interim).trim();
    };
    recognition.onerror = function (event) {
      var messages = { 'not-allowed': 'Microphone permission was denied. Allow it in browser settings or type instead.',
        'service-not-allowed': 'Speech service is not allowed in this browser.', 'network': 'Speech recognition needs a network connection. Your text is kept; type or retry.',
        'no-speech': 'No speech detected. Try again closer to the microphone.', 'language-not-supported': 'This language is not supported by this browser speech service.',
        'audio-capture': 'No microphone was found.' };
      report({ 'not-allowed': 'permission_denied', 'service-not-allowed': 'service_denied', 'network': 'network', 'no-speech': 'no_speech', 'language-not-supported': 'language_unsupported', 'audio-capture': 'no_microphone' }[event.error] || 'other');
      state.textContent = messages[event.error] || ('Recognition stopped (' + event.error + '). Your text is kept.');
    };
    recognition.onend = function () { start.disabled = consent ? !consent.checked : false; stop.disabled = true; if (state.textContent === 'Listening…') state.textContent = 'Stopped. Review the transcript, then insert it.'; };
    try { recognition.start(); } catch (e) { state.textContent = 'Could not start recognition. Type instead.'; }
  });
  stop.addEventListener('click', function () { if (recognition) recognition.stop(); });
})();
