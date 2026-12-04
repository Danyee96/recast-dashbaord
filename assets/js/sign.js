/* Signature pad (draw with finger / mouse / pen) + typed signature. */
(function () {
  var form = document.getElementById('sign');
  if (!form) return;
  var canvas = document.getElementById('sigCanvas');
  var pad = document.getElementById('sigPad');
  var ctx = canvas.getContext('2d');
  var typeInput = document.getElementById('sigType');
  var dataInput = document.getElementById('sigData');
  var nameInput = document.getElementById('signerName');
  var typed = document.getElementById('typedPreview');
  var typedEmpty = document.getElementById('typedEmpty');
  var agree = document.getElementById('agree');
  var errBox = document.getElementById('signError');
  var strokes = [];   // [[{x,y}, ...], ...] in CSS pixels
  var current = null;

  // ---- canvas sizing (sharp on retina, keeps strokes on resize)
  function resize() {
    var r = canvas.getBoundingClientRect();
    var dpr = window.devicePixelRatio || 1;
    canvas.width = Math.round(r.width * dpr);
    canvas.height = Math.round(r.height * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    redraw();
  }
  function style() {
    ctx.lineWidth = 2.6; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#10204a';
  }
  function drawStroke(s) {
    if (!s.length) return;
    style();
    ctx.beginPath();
    ctx.moveTo(s[0].x, s[0].y);
    if (s.length === 1) { ctx.lineTo(s[0].x + 0.1, s[0].y + 0.1); }
    for (var i = 1; i < s.length - 1; i++) {   // smooth with mid-point curves
      var mx = (s[i].x + s[i + 1].x) / 2, my = (s[i].y + s[i + 1].y) / 2;
      ctx.quadraticCurveTo(s[i].x, s[i].y, mx, my);
    }
    if (s.length > 1) ctx.lineTo(s[s.length - 1].x, s[s.length - 1].y);
    ctx.stroke();
  }
  function redraw() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    strokes.forEach(drawStroke);
    pad.classList.toggle('has-ink', strokes.length > 0);
  }
  function point(e) {
    var r = canvas.getBoundingClientRect();
    return { x: e.clientX - r.left, y: e.clientY - r.top };
  }

  canvas.addEventListener('pointerdown', function (e) {
    e.preventDefault();
    canvas.setPointerCapture(e.pointerId);
    current = [point(e)];
    strokes.push(current);
    redraw();
    setError('');
  });
  canvas.addEventListener('pointermove', function (e) {
    if (!current) return;
    e.preventDefault();
    var p = point(e), last = current[current.length - 1];
    if (Math.abs(p.x - last.x) + Math.abs(p.y - last.y) < 1.5) return;
    current.push(p);
    redraw();
  });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
    canvas.addEventListener(ev, function () { current = null; });
  });
  document.getElementById('sigClear').addEventListener('click', function () { strokes = []; redraw(); });
  window.addEventListener('resize', resize);

  // ---- export: crop to the ink, white background → small PNG
  function exportPng() {
    var pts = [].concat.apply([], strokes);
    var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    pts.forEach(function (p) { minX = Math.min(minX, p.x); minY = Math.min(minY, p.y); maxX = Math.max(maxX, p.x); maxY = Math.max(maxY, p.y); });
    var pad2 = 10, w = maxX - minX + pad2 * 2, h = maxY - minY + pad2 * 2;
    var scale = Math.min(2, 700 / w);
    var out = document.createElement('canvas');
    out.width = Math.max(40, Math.round(w * scale));
    out.height = Math.max(20, Math.round(h * scale));
    var c = out.getContext('2d');
    c.setTransform(scale, 0, 0, scale, (-minX + pad2) * scale, (-minY + pad2) * scale);
    var saved = ctx; ctx = c;
    strokes.forEach(drawStroke);
    ctx = saved;
    return out.toDataURL('image/png');
  }

  // ---- tabs
  function setTab(t) {
    typeInput.value = t;
    form.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('is-active', b.dataset.tab === t); });
    form.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== t; });
    if (t === 'draw') resize();
    updateTyped();
    setError('');
  }
  form.querySelectorAll('[data-tab]').forEach(function (b) {
    b.addEventListener('click', function () { setTab(b.dataset.tab); });
  });

  function updateTyped() {
    var v = nameInput.value.trim();
    typed.textContent = v;
    typedEmpty.style.display = v ? 'none' : '';
  }
  nameInput.addEventListener('input', function () { updateTyped(); setError(''); });

  agree.addEventListener('change', function () {
    agree.closest('.tf-terms').classList.toggle('is-checked', agree.checked);
    if (agree.checked) setError('');
  });

  function setError(msg) {
    errBox.querySelector('span').textContent = msg;
    errBox.classList.toggle('show', !!msg);
  }

  form.addEventListener('submit', function (e) {
    var name = nameInput.value.trim();
    var msg = '';
    if (name.length < 2) msg = 'Please type your full name.';
    else if (typeInput.value === 'draw' && !strokes.length) msg = 'Please draw your signature in the box — or switch to Type.';
    else if (!agree.checked) msg = 'Please tick the box to confirm you agree.';
    if (msg) { e.preventDefault(); setError(msg); return; }
    dataInput.value = typeInput.value === 'draw' ? exportPng() : name;
    var btn = document.getElementById('signBtn');
    btn.disabled = true;
    btn.textContent = 'Signing…';
  });

  setTab(typeInput.value === 'type' ? 'type' : 'draw');
})();
