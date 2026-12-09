// Drag-to-place helper. Coordinates are canonical A4 millimetres; the server re-validates everything.
(function () {
  'use strict';
  var box = document.getElementById('page-box'); if (!box) return;
  var img = document.getElementById('sig-drag'), x = document.getElementById('sig-x'), y = document.getElementById('sig-y'), w = document.getElementById('sig-w');
  var select = document.getElementById('sig-image'), warning = document.getElementById('sig-warning');
  var PAGE_W = 210, PAGE_H = 297;
  function scale() { return box.clientWidth / PAGE_W; }
  function ratio() { return parseFloat(select.selectedOptions[0].dataset.ratio) || 0.3; }
  function draw() {
    var s = scale(), width = parseFloat(w.value) || 45, height = width * ratio();
    img.style.left = (parseFloat(x.value) || 0) * s + 'px'; img.style.top = (parseFloat(y.value) || 0) * s + 'px'; img.style.width = width * s + 'px';
    var off = x.value < 0 || y.value < 0 || +x.value + width > PAGE_W || +y.value + height > PAGE_H;
    warning.hidden = !off; warning.textContent = off ? 'The signature extends outside the page. Move it fully onto the page.' : '';
  }
  select.addEventListener('change', function () { img.src = '/signatures/' + select.value + '/image'; draw(); });
  [x, y, w].forEach(function (input) { input.addEventListener('input', draw); });
  var dragging = null;
  img.addEventListener('pointerdown', function (e) { dragging = { dx: e.offsetX, dy: e.offsetY }; img.setPointerCapture(e.pointerId); });
  img.addEventListener('pointermove', function (e) {
    if (!dragging) return; var rect = box.getBoundingClientRect(), s = scale();
    x.value = ((e.clientX - rect.left - dragging.dx) / s).toFixed(1); y.value = ((e.clientY - rect.top - dragging.dy) / s).toFixed(1); draw();
  });
  img.addEventListener('pointerup', function () { dragging = null; });
  window.addEventListener('resize', draw); img.addEventListener('load', draw); draw();
})();
