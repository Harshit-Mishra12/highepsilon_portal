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
  var kbTarget = lastTarget;
  var savedRange = null;
  function saveEditorSelection() {
    if (!editor) return;
    var sel = window.getSelection();
    if (sel && sel.rangeCount > 0) {
      var r = sel.getRangeAt(0);
      if (editor.contains(r.commonAncestorContainer)) savedRange = r.cloneRange();
    }
  }
  function targetLabel(el) {
    if (!el) return 'None';
    if (el === editor) return 'Body';
    if (el === text) return 'Dictation transcript';
    var lbl = el.closest('label');
    if (lbl && lbl.firstChild && lbl.firstChild.nodeType === 3) return lbl.firstChild.textContent.trim();
    return el.getAttribute('name') || 'Field';
  }
  var kbTargetEl = document.getElementById('hindi-kb-target');
  function updateKbLabel() { if (kbTargetEl) kbTargetEl.textContent = 'Typing into: ' + targetLabel(kbTarget); }

  form.addEventListener('focusin', function (e) {
    if (e.target.matches('[data-dictation-target]')) { lastTarget = e.target; kbTarget = e.target; updateKbLabel(); }
    else if (e.target === text) { kbTarget = text; updateKbLabel(); }
  });
  if (editor) {
    editor.addEventListener('focus', function () { lastTarget = editor; kbTarget = editor; updateKbLabel(); saveEditorSelection(); });
    editor.addEventListener('keyup', saveEditorSelection);
    editor.addEventListener('mouseup', saveEditorSelection);
  }
  if (text) text.addEventListener('focus', function () { kbTarget = text; updateKbLabel(); });
  updateKbLabel();

  // ---- Hindi Virtual Keyboard & Smart Phonetic Helper ----
  var kbToggle = document.getElementById('hindi-kb-toggle');
  var kbPanel = document.getElementById('hindi-kb');
  var kbKeys = document.getElementById('hindi-kb-keys');
  var phInput = document.getElementById('hindi-phonetic-input');
  var phPreview = document.getElementById('hindi-phonetic-preview');
  var phInsert = document.getElementById('hindi-phonetic-insert');

  function insertIntoTarget(target, str) {
    if (!target || !str) return;
    if (target === editor) {
      editor.focus();
      var sel = window.getSelection();
      if (savedRange && editor.contains(savedRange.commonAncestorContainer)) {
        sel.removeAllRanges();
        sel.addRange(savedRange);
      }
      document.execCommand('insertText', false, str);
      saveEditorSelection();
      if (source) source.value = editor.innerHTML;
    } else {
      target.focus();
      var startPos = typeof target.selectionStart === 'number' ? target.selectionStart : target.value.length;
      var endPos = typeof target.selectionEnd === 'number' ? target.selectionEnd : startPos;
      target.value = target.value.slice(0, startPos) + str + target.value.slice(endPos);
      var nextPos = startPos + str.length;
      if (typeof target.setSelectionRange === 'function') target.setSelectionRange(nextPos, nextPos);
    }
    dirty = true;
  }

  function backspaceTarget(target) {
    if (!target) return;
    if (target === editor) {
      editor.focus();
      var sel = window.getSelection();
      if (savedRange && editor.contains(savedRange.commonAncestorContainer)) {
        sel.removeAllRanges();
        sel.addRange(savedRange);
      }
      document.execCommand('delete', false, null);
      saveEditorSelection();
      if (source) source.value = editor.innerHTML;
    } else {
      target.focus();
      var s = typeof target.selectionStart === 'number' ? target.selectionStart : target.value.length;
      var e = typeof target.selectionEnd === 'number' ? target.selectionEnd : s;
      if (s !== e) {
        target.value = target.value.slice(0, s) + target.value.slice(e);
        target.setSelectionRange(s, s);
      } else if (s > 0) {
        target.value = target.value.slice(0, s - 1) + target.value.slice(s);
        target.setSelectionRange(s - 1, s - 1);
      }
    }
    dirty = true;
  }

  // Phonetic Roman-to-Devanagari transliterator for fast Hinglish typing
  function toDevanagari(input) {
    var vowels = { aa: 'आ', A: 'आ', ii: 'ई', ee: 'ई', I: 'ई', uu: 'ऊ', oo: 'ऊ', U: 'ऊ', ai: 'ऐ', au: 'औ', ou: 'औ', ri: 'ऋ', a: 'अ', i: 'इ', u: 'उ', e: 'ए', o: 'ओ' };
    var matras = { aa: 'ा', A: 'ा', ii: 'ी', ee: 'ी', I: 'ी', uu: 'ू', oo: 'ू', U: 'ू', ai: 'ै', au: 'ौ', ou: 'ौ', ri: 'ृ', a: '', i: 'ि', u: 'ु', e: 'े', o: 'ो' };
    var cons = {
      ksh: 'क्ष', gya: 'ज्ञ', shr: 'श्र', kh: 'ख', gh: 'घ', ng: 'ङ', chh: 'छ', ch: 'च', jh: 'झ', nj: 'ञ',
      Th: 'ठ', Dh: 'ढ', th: 'थ', dh: 'ध', ph: 'फ', bh: 'भ', sh: 'श', Sh: 'ष',
      k: 'क', g: 'ग', c: 'च', j: 'ज', T: 'ट', D: 'ड', N: 'ण', t: 'त', d: 'द', n: 'न',
      p: 'प', f: 'फ', b: 'ब', m: 'म', y: 'य', r: 'र', l: 'ल', v: 'व', w: 'व', s: 'स', h: 'ह',
      q: 'क़', x: 'क्स', z: 'ज़', R: 'ड़'
    };
    var out = '', i = 0, len = input.length;
    while (i < len) {
      var ch = input[i];
      if (!/[a-zA-Z]/.test(ch)) { out += ch; i++; continue; }
      if (ch === 'M') { out += 'ं'; i++; continue; }
      if (ch === 'H') { out += 'ः'; i++; continue; }
      var matchedC = null;
      for (var cl = 3; cl >= 1; cl--) {
        var subC = input.slice(i, i + cl);
        if (cons[subC]) { matchedC = subC; break; }
      }
      if (matchedC) {
        out += cons[matchedC];
        i += matchedC.length;
        var matchedV = null;
        for (var vl = 2; vl >= 1; vl--) {
          var subV = input.slice(i, i + vl);
          if (Object.prototype.hasOwnProperty.call(matras, subV)) { matchedV = subV; break; }
        }
        if (matchedV) {
          out += matras[matchedV];
          i += matchedV.length;
        } else if (i < len && /[a-zA-Z]/.test(input[i])) {
          out += '्';
        }
      } else {
        var matchedIndV = null;
        for (var ivl = 2; ivl >= 1; ivl--) {
          var subIV = input.slice(i, i + ivl);
          if (vowels[subIV]) { matchedIndV = subIV; break; }
        }
        if (matchedIndV) { out += vowels[matchedIndV]; i += matchedIndV.length; }
        else { out += ch; i++; }
      }
    }
    return out;
  }

  if (kbToggle && kbPanel && kbKeys) {
    var rows = [
      ['अ','आ','इ','ई','उ','ऊ','ऋ','ए','ऐ','ओ','औ','अं','अः'],
      ['ा','ि','ी','ु','ू','ृ','े','ै','ो','ौ','ं','ः','ँ','्','़'],
      ['क','ख','ग','घ','ङ','च','छ','ज','झ','ञ','ट','ठ','ड','ढ','ण'],
      ['त','थ','द','ध','न','प','फ','ब','भ','म','य','र','ल','व'],
      ['श','ष','स','ह','क्ष','त्र','ज्ञ','श्र','ड़','ढ़','।','॥',',','.','?'],
      ['०','१','२','३','४','५','६','७','८','९','Space','Backspace','Enter']
    ];
    rows.forEach(function (row) {
      var rowEl = document.createElement('div');
      rowEl.className = 'hindi-kb-row';
      row.forEach(function (key) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hindi-kb-key' + (key.length > 2 ? ' wide' : '');
        btn.textContent = key;
        btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
        btn.addEventListener('click', function () {
          if (!kbTarget) kbTarget = lastTarget || editor || text;
          if (key === 'Backspace') backspaceTarget(kbTarget);
          else if (key === 'Space') insertIntoTarget(kbTarget, ' ');
          else if (key === 'Enter') insertIntoTarget(kbTarget, '\n');
          else insertIntoTarget(kbTarget, key);
        });
        rowEl.appendChild(btn);
      });
      kbKeys.appendChild(rowEl);
    });
    kbToggle.addEventListener('click', function () {
      kbPanel.hidden = !kbPanel.hidden;
      kbToggle.textContent = kbPanel.hidden ? 'Open Hindi keyboard' : 'Close Hindi keyboard';
      updateKbLabel();
    });
    if (phInput && phPreview && phInsert) {
      var syncPhonetic = function () { phPreview.textContent = phInput.value ? '→ ' + toDevanagari(phInput.value) : ''; };
      phInput.addEventListener('input', syncPhonetic);
      var commitPhonetic = function (suffix) {
        var converted = toDevanagari(phInput.value.trim());
        if (!converted) return;
        insertIntoTarget(kbTarget || lastTarget || editor || text, converted + (suffix || ''));
        phInput.value = ''; syncPhonetic();
      };
      phInput.addEventListener('keydown', function (e) {
        if (e.key === ' ' || e.key === 'Enter') {
          e.preventDefault();
          commitPhonetic(e.key === ' ' ? ' ' : '');
        }
      });
      phInsert.addEventListener('mousedown', function (e) { e.preventDefault(); });
      phInsert.addEventListener('click', function () { commitPhonetic(''); });
    }
  }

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
