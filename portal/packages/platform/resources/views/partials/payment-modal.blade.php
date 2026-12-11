{{-- The payment window shown while a simulated payment is processed. Without JavaScript the form simply submits. --}}
@php([$nextUrl, $nextLabel, $nextHint] = match ($order->purpose) {
    'export' => [$snapshot['return'], 'Back to your document', 'Now press “Produce final PDF” to get your file.'],
    'plan' => ['/practices/'.$order->practice_id.'/billing', 'View your plan', 'Your firm’s plan is now active.'],
    default => ['/bookings', 'View my bookings', 'Your consultation is confirmed.'],
})
<dialog id="pay-modal" class="pay-modal" aria-labelledby="pay-title">
  <p class="pay-demo">PAYMENT SIMULATOR · no money moves</p>
  <div class="pay-icon" id="pay-icon" aria-hidden="true"></div>
  <h3 id="pay-title" aria-live="polite"></h3>
  <p class="pay-amount">INR {{ \HighEpsilon\Platform\Support\Money::format($order->amount_minor) }}</p>
  <ol class="pay-steps" id="pay-steps"><li>Connecting to the payment gateway</li><li>Processing your payment</li><li>Confirming with the bank</li></ol>
  <p id="pay-message"></p>
  <p class="hint" id="pay-reference" hidden>Reference {{ $order->provider_ref }}</p>
  <div class="actions pay-actions" id="pay-actions" hidden>
    <a class="button" id="pay-next" href="{{ $nextUrl }}">{{ $nextLabel }}</a>
    <a href="/payments/{{ $order->provider_ref }}/receipt">View receipt</a>
  </div>
</dialog>
<style>
.pay-methods{display:flex;gap:18px;flex-wrap:wrap}
.pay-methods label{display:flex;gap:6px;align-items:center;margin:0}
.pay-methods input{width:auto;margin:0}
.pay-modal{width:min(420px,92vw);border:0;border-radius:var(--radius);padding:26px;text-align:center;color:var(--text);background:var(--surface);box-shadow:0 24px 70px rgba(15,29,46,.35)}
.pay-modal::backdrop{background:rgba(15,29,46,.6)}
.pay-demo{margin:0 0 18px;font-size:11px;letter-spacing:.12em;color:var(--subtle)}
.pay-icon{width:64px;height:64px;margin:0 auto 12px;border-radius:50%;display:grid;place-items:center;font-size:34px;line-height:1}
.pay-icon.busy{border:5px solid var(--line);border-top-color:var(--brass);animation:pay-spin .9s linear infinite}
.pay-icon.done{background:var(--success-bg);color:var(--success);animation:pay-pop .35s ease-out}
.pay-icon.done::after{content:"✓"}
.pay-icon.failed{background:var(--danger-bg);color:var(--danger);animation:pay-pop .35s ease-out}
.pay-icon.failed::after{content:"✕"}
.pay-amount{font-family:var(--serif);font-size:22px;margin:4px 0 14px}
.pay-steps{list-style:none;margin:0 auto;padding:0;display:inline-block;text-align:left;color:var(--subtle)}
.pay-steps li::before{content:"○";display:inline-block;width:22px}
.pay-steps li.now{color:var(--text);font-weight:600}
.pay-steps li.now::before{content:"●";color:var(--brass)}
.pay-steps li.ok{color:var(--success)}
.pay-steps li.ok::before{content:"✓"}
.pay-actions{justify-content:center;align-items:center}
.pay-modal [hidden]{display:none}
@keyframes pay-spin{to{transform:rotate(360deg)}}
@keyframes pay-pop{from{transform:scale(.5);opacity:0}to{transform:scale(1);opacity:1}}
</style>
<script>
(function(){
  var form=document.getElementById('pay-form'), modal=document.getElementById('pay-modal');
  if(!form||!modal||!modal.showModal||!window.fetch) return;
  var $=function(id){return document.getElementById(id);};
  var steps=$('pay-steps').children, busy=false;
  var wait=function(ms){return new Promise(function(r){setTimeout(r,ms);});};
  modal.addEventListener('cancel',function(e){ if(busy) e.preventDefault(); });
  function step(n){ for(var i=0;i<steps.length;i++) steps[i].className=i<n?'ok':(i===n?'now':''); }
  function finish(kind,title,message){
    busy=false;
    $('pay-icon').className='pay-icon '+kind; $('pay-title').textContent=title; $('pay-message').textContent=message;
    $('pay-steps').hidden=true; $('pay-reference').hidden=false; $('pay-actions').hidden=false;
    $('pay-next').hidden=kind!=='done';
  }
  form.addEventListener('submit',function(e){
    var outcome=e.submitter&&e.submitter.value;
    if(outcome!=='success'&&outcome!=='failure') return;
    e.preventDefault();
    if(busy) return;
    busy=true;
    var data=new FormData(form); data.append('outcome',outcome);
    var method=document.querySelector('input[name=pay-method]:checked');
    $('pay-icon').className='pay-icon busy'; $('pay-title').textContent='Processing '+(method?method.value+' ':'')+'payment…';
    $('pay-message').textContent='Please do not close or refresh this page.';
    modal.showModal(); step(0);
    var request=fetch(form.action,{method:'POST',body:data,credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}})
      .then(function(r){ if(!r.ok) throw new Error(r.status); return r.json(); })
      .then(function(json){ return json.flash||''; });
    request.catch(function(){});
    wait(1100).then(function(){ step(1); return wait(1400); }).then(function(){ step(2); return wait(1100); }).then(function(){ return request; }).then(function(flash){
      if(flash==='Payment verified.') finish('done','Payment successful',@json($nextHint));
      else finish('failed',outcome==='failure'?'Payment failed':'Payment needs attention',flash||'Check the receipt for the current status.');
    }).catch(function(){
      finish('failed','Could not confirm the payment','Open the receipt to check the status before paying again.');
    });
  });
})();
</script>
