<section class="card dictation" id="dictation" hidden><h3>Dictation</h3><p class="hint" id="dictation-support"></p>
<label>Language<select id="dictation-lang"><option value="en-IN">English (India)</option><option value="hi-IN">Hindi</option><option value="hi-IN" data-mode="hinglish">Hinglish (mixed Hindi/English — tested mode, not guaranteed)</option></select></label>
<label><span><input type="checkbox" id="dictation-consent"> I understand that my browser or phone sends my speech to its own speech service, which may need the internet. HighEpsilon does not receive or keep the audio.</span></label>
<div class="actions"><button type="button" id="dictation-start">Start dictation</button><button type="button" id="dictation-stop" class="secondary" disabled>Stop</button><button type="button" id="hindi-kb-toggle" class="secondary">Open Hindi keyboard</button><span id="dictation-state" aria-live="polite"></span></div>
<div id="hindi-kb" class="hindi-kb" hidden>
<div class="hindi-kb-head"><strong>Hindi keyboard (हिन्दी कीबोर्ड)</strong> <span class="hint" id="hindi-kb-target">Target: Body</span></div>
<div class="hindi-kb-phonetic"><input type="text" id="hindi-phonetic-input" placeholder="Type Hinglish to convert (e.g. namaste, kanoon, arzi) + Space" autocomplete="off"><span class="hint" id="hindi-phonetic-preview"></span><button type="button" id="hindi-phonetic-insert" class="secondary small">Insert</button></div>
<div id="hindi-kb-keys" class="hindi-kb-keys" aria-label="Devanagari keyboard"></div>
</div>
<label>Transcript (review and correct before inserting)<textarea id="dictation-text" rows="4"></textarea></label>
<button type="button" id="dictation-insert" class="secondary">Insert into the last selected field</button>
<p class="hint">Speech is processed by your browser or operating system speech service and may need a network connection. HighEpsilon does not store the audio. Typed text is never lost if recognition fails.</p></section>
