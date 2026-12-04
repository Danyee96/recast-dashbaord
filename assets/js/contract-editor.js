/* Contract & template editor: placeholders, templates and live preview. */
(function () {
  var dataEl = document.getElementById('editorData');
  var body = document.getElementById('cBody');
  if (!dataEl || !body) return;
  var data = JSON.parse(dataEl.textContent);
  var title = document.getElementById('cTitle');
  var creatorSel = document.getElementById('creatorSelect');
  var rName = document.getElementById('recipientName');
  var rEmail = document.getElementById('recipientEmail');
  var tplSel = document.getElementById('templateSelect');
  var pvTitle = document.getElementById('pvTitle');
  var pvBody = document.getElementById('pvBody');
  var pvMissing = document.getElementById('pvMissing');
  var dirty = false;

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function vars() {
    var v = Object.assign({}, data.base || {});
    if (creatorSel && data.creators[creatorSel.value]) v = Object.assign(v, data.creators[creatorSel.value]);
    if (rName && rName.value.trim()) { v.name = rName.value.trim(); if (!v._haslegal) v.legal_name = v.name; }
    if (rEmail && rEmail.value.trim()) v.email = rEmail.value.trim();
    return v;
  }

  // Same rules as render_contract_html() in includes/contracts.php
  function render(text, v, missing) {
    function inline(s) {
      s = esc(s).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
      return s.replace(/\{\{\s*([a-z_]+)\s*\}\}/gi, function (m, k) {
        k = k.toLowerCase();
        if (v && v[k] && String(v[k]).trim()) return '<span class="ph-filled">' + esc(v[k]) + '</span>';
        missing[k] = true;
        return '<mark>{{' + esc(k) + '}}</mark>';
      });
    }
    var html = '', para = [], inList = false;
    function flush() { if (para.length) { html += '<p>' + para.join('<br>') + '</p>'; para = []; } }
    function close() { if (inList) { html += '</ul>'; inList = false; } }
    text.split(/\r?\n/).forEach(function (line) {
      var t = line.trim(), m;
      if (!t) { flush(); close(); }
      else if (t.indexOf('## ') === 0) { flush(); close(); html += '<h3>' + inline(t.slice(3)) + '</h3>'; }
      else if (t.indexOf('# ') === 0) { flush(); close(); html += '<h2>' + inline(t.slice(2)) + '</h2>'; }
      else if ((m = t.match(/^[-*•]\s+(.*)$/))) { flush(); if (!inList) { html += '<ul>'; inList = true; } html += '<li>' + inline(m[1]) + '</li>'; }
      else { close(); para.push(inline(t)); }
    });
    flush(); close();
    return html;
  }

  function update() {
    if (!pvBody) return;
    var v = creatorSel ? vars() : null, missing = {};
    pvTitle.innerHTML = title.value.trim() ? render(title.value, v, missing).replace(/^<p>|<\/p>$/g, '') : '<span class="muted">Contract title</span>';
    pvBody.innerHTML = body.value.trim() ? render(body.value, v, missing) : '<p class="muted">The contract text will appear here.</p>';
    var keys = Object.keys(missing);
    if (pvMissing) {
      pvMissing.textContent = !creatorSel ? '' : keys.length
        ? 'No value yet for: ' + keys.map(function (k) { return '{{' + k + '}}'; }).join(', ') + ' — highlighted in yellow.'
        : '';
    }
  }

  function insertAtCursor(el, text) {
    var s = el.selectionStart, e = el.selectionEnd;
    el.value = el.value.slice(0, s) + text + el.value.slice(e);
    el.selectionStart = el.selectionEnd = s + text.length;
    el.focus();
    dirty = true;
    update();
  }

  var lastFocused = body;
  [title, body].forEach(function (el) { el.addEventListener('focus', function () { lastFocused = el; }); });
  document.querySelectorAll('[data-ph]').forEach(function (b) {
    b.addEventListener('click', function () { insertAtCursor(lastFocused, '{{' + b.dataset.ph + '}}'); });
  });

  if (tplSel) {
    tplSel.addEventListener('change', function () {
      var t = data.templates[tplSel.value];
      if (!t) return;
      if (body.value.trim() && !confirm('Replace the current text with "' + t.name + '"?')) { tplSel.value = ''; return; }
      body.value = t.body;
      if (t.title) title.value = t.title;
      tplSel.value = '';
      dirty = true;
      update();
    });
  }

  [title, body, rName, rEmail, creatorSel].forEach(function (el) {
    if (!el) return;
    el.addEventListener('input', function () { dirty = true; update(); });
    el.addEventListener('change', update);
  });
  if (creatorSel) {
    creatorSel.addEventListener('change', function () {
      var c = data.creators[creatorSel.value];
      if (rName) rName.placeholder = c ? c.name : 'Full name of the person signing';
      if (rEmail) rEmail.placeholder = c ? (c.email || 'No email on file') : 'name@example.com';
    });
    creatorSel.dispatchEvent(new Event('change'));
  }

  var form = body.closest('form');
  form.addEventListener('submit', function (e) {
    var btn = e.submitter;
    if (btn && btn.hasAttribute('data-send')) {
      var missing = {}; render(title.value + '\n' + body.value, vars(), missing);
      if (Object.keys(missing).length) {
        e.preventDefault();
        alert('Some details have no value for this signer: ' + Object.keys(missing).map(function (k) { return '{{' + k + '}}'; }).join(', ') + '\nType them in directly, or remove them.');
        return;
      }
      if (!confirm('Create the signing link? After this the contract text is locked.')) { e.preventDefault(); return; }
    }
    dirty = false;
  });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  update();
})();
