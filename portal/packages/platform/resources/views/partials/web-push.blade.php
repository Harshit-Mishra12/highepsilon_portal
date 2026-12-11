{{-- Browser notifications (Firebase). Shown only on the Website when a Firebase web configuration is set. --}}
@php($firebase = \HighEpsilon\Platform\Push\WebConfig::get())
@if($firebase)
@if($button ?? false)
<div class="card" id="web-push" hidden>
  <p>Get a notification on this device when something new arrives, even when this page is closed.</p>
  <button type="button" id="web-push-enable">Turn on notifications</button>
  <p class="muted" id="web-push-status" role="status"></p>
</div>
@endif
<script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.14.1/firebase-messaging-compat.js"></script>
<script>
(function () {
  if (!window.firebase || !('serviceWorker' in navigator) || !('Notification' in window) || !firebase.messaging.isSupported()) return;
  firebase.initializeApp(@json($firebase['app']));
  var card = document.getElementById('web-push');
  var status = document.getElementById('web-push-status');

  function register() {
    return navigator.serviceWorker.register('/firebase-messaging-sw.js')
      .then(function (worker) { return firebase.messaging().getToken({ vapidKey: @json($firebase['vapid']), serviceWorkerRegistration: worker }); })
      .then(function (token) {
        return fetch('/devices', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()), 'X-Requested-With': 'XMLHttpRequest' },
          body: JSON.stringify({ token: token, platform: 'web' })
        });
      })
      .then(function (response) { if (!response.ok) throw new Error('refused'); });
  }

  // Already allowed: keep this browser registered (needed again after each sign-in).
  if (Notification.permission === 'granted') { register().catch(function () {}); return; }
  if (!card || Notification.permission === 'denied') return;
  card.hidden = false;
  document.getElementById('web-push-enable').addEventListener('click', function () {
    Notification.requestPermission().then(function (answer) {
      if (answer !== 'granted') { status.textContent = 'Notifications are blocked in your browser settings.'; return; }
      register()
        .then(function () { status.textContent = 'Notifications are on for this device.'; })
        .catch(function () { status.textContent = 'Notifications could not be turned on. Please try again.'; });
    });
  });
})();
</script>
@endif
