/* Recast form builder — add, edit, reorder and remove questions. */
(function () {
  var root = document.getElementById('builder');
  if (!root) return;

  var cfg = JSON.parse(root.dataset.config);
  var questions = [];
  try { questions = JSON.parse(root.dataset.questions) || []; } catch (e) { questions = []; }
  var open = -1;      // index of the expanded card
  var dirty = false;

  var ICON = {
    up: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg>',
    copy: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="8.5" y="8.5" width="11" height="11" rx="2.5"/><path d="M15.5 8.5V6A1.5 1.5 0 0 0 14 4.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg>',
    trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 7h14M10 4h4M7 7l1 13h8l1-13"/></svg>',
    chevron: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>'
  };
  var DEFAULT_OPTIONS = ['Option 1', 'Option 2'];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function options(map, selected) {
    return Object.keys(map).map(function (k) {
      return '<option value="' + esc(k) + '"' + (k === (selected || '') ? ' selected' : '') + '>' + esc(map[k]) + '</option>';
    }).join('');
  }
  function hasOptions(t) { return t === 'choice' || t === 'multi'; }
  function hasPlaceholder(t) { return t === 'text' || t === 'email' || t === 'textarea'; }
  function canMap(t) { return t !== 'file' && t !== 'multi'; }

  function card(q, i) {
    var isOpen = i === open;
    var summary =
      '<button type="button" class="qb-summary" data-toggle="' + i + '">' +
        '<span class="qb-num">' + (i + 1) + '</span>' +
        '<span class="qb-title">' + (q.label ? esc(q.label) : '<em class="muted">Untitled question</em>') + '</span>' +
        '<span class="qb-meta">' +
          '<span class="tag">' + esc(cfg.types[q.type] || q.type) + '</span>' +
          (q.required ? '<span class="tag tag-blue">Required</span>' : '') +
          (q.group && q.group !== 'basic' ? '<span class="tag">' + esc(q.group === 'contract' ? 'Contract' : 'Stats') + '</span>' : '') +
        '</span>' +
        '<span class="qb-chev">' + ICON.chevron + '</span>' +
      '</button>';

    var body = '';
    if (isOpen) {
      body =
        '<div class="qb-body">' +
          '<div class="qb-row2">' +
            '<label class="field"><span>Question</span><input class="input" data-f="label" value="' + esc(q.label) + '" placeholder="e.g. What\'s your Discord username?"></label>' +
            '<label class="field"><span>Answer type</span><select class="input" data-f="type">' + options(cfg.types, q.type) + '</select></label>' +
          '</div>' +
          '<label class="field"><span>Help text (optional)</span><input class="input" data-f="help" value="' + esc(q.help) + '" placeholder="Small text under the question"></label>' +
          (hasPlaceholder(q.type) ? '<label class="field"><span>Placeholder (optional)</span><input class="input" data-f="placeholder" value="' + esc(q.placeholder) + '" placeholder="Grey example text inside the box"></label>' : '') +
          (hasOptions(q.type) ? '<label class="field"><span>Options — one per line (max 26)</span><textarea class="input" data-f="options" rows="5">' + esc((q.options || []).join('\n')) + '</textarea></label>' : '') +
          (q.type === 'file' ? '<p class="muted" style="font-size:13px;margin:0 0 14px">Creators can upload JPG, PNG, WEBP or PDF files. Only signed-in team members who can see this answer can open them.</p>' : '') +
          '<div class="qb-row3">' +
            '<label class="field"><span>Who in the team can see the answer</span><select class="input" data-f="group">' + options(cfg.groups, q.group) + '</select></label>' +
            (canMap(q.type) ? '<label class="field"><span>Also use it as</span><select class="input" data-f="column">' + options(cfg.columns, q.column) + '</select></label>' : '<div></div>') +
          '</div>' +
          '<div class="qb-foot">' +
            '<label class="switch"><input type="checkbox" data-f="required"' + (q.required ? ' checked' : '') + '><i></i><span>Required</span></label>' +
            '<div class="qb-tools">' +
              '<button type="button" class="btn btn-sm" data-move="-1" title="Move up"' + (i === 0 ? ' disabled' : '') + '>' + ICON.up + '</button>' +
              '<button type="button" class="btn btn-sm" data-move="1" title="Move down"' + (i === questions.length - 1 ? ' disabled' : '') + '>' + ICON.down + '</button>' +
              '<button type="button" class="btn btn-sm" data-dup title="Duplicate">' + ICON.copy + '</button>' +
              '<button type="button" class="btn btn-sm btn-danger" data-del title="Delete">' + ICON.trash + '</button>' +
            '</div>' +
          '</div>' +
        '</div>';
    }
    return '<div class="qb-card' + (isOpen ? ' is-open' : '') + '" data-i="' + i + '">' + summary + body + '</div>';
  }

  function render(focusLabel) {
    root.innerHTML = questions.length
      ? questions.map(card).join('')
      : '<div class="empty" style="padding:30px">No questions yet. Add one below.</div>';
    document.getElementById('qCount').textContent = questions.length + ' question' + (questions.length === 1 ? '' : 's');
    if (focusLabel && open > -1) {
      var el = root.querySelector('.qb-card.is-open [data-f="label"]');
      if (el) { el.focus(); el.select(); }
    }
  }

  function markDirty() { dirty = true; }

  // ---- edits (no full re-render while typing)
  root.addEventListener('input', function (e) {
    var f = e.target.dataset.f;
    if (!f) return;
    var i = +e.target.closest('.qb-card').dataset.i;
    var q = questions[i];
    if (f === 'options') q.options = e.target.value.split('\n');
    else if (f === 'required') q.required = e.target.checked;
    else if (f !== 'type' && f !== 'group' && f !== 'column') q[f] = e.target.value;
    if (f === 'label') {
      var t = e.target.closest('.qb-card').querySelector('.qb-title');
      t.innerHTML = e.target.value ? esc(e.target.value) : '<em class="muted">Untitled question</em>';
    }
    markDirty();
  });

  root.addEventListener('change', function (e) {
    var f = e.target.dataset.f;
    if (!f) return;
    var i = +e.target.closest('.qb-card').dataset.i;
    var q = questions[i];
    if (f === 'type') {
      q.type = e.target.value;
      if (hasOptions(q.type) && !(q.options && q.options.filter(Boolean).length)) q.options = DEFAULT_OPTIONS.slice();
      if (!canMap(q.type)) q.column = '';
      if (q.type === 'file' && q.group === 'basic') q.group = 'audience';
      render();
    } else if (f === 'group' || f === 'column') {
      q[f] = e.target.value;
      if (f === 'column' && q.column) {   // one question per mapped field
        questions.forEach(function (o, j) { if (j !== i && o.column === q.column) o.column = ''; });
      }
      render();
    } else if (f === 'required') {
      q.required = e.target.checked;
      render();
    }
    markDirty();
  });

  // ---- buttons
  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-toggle]');
    if (t) {
      var idx = +t.dataset.toggle;
      open = open === idx ? -1 : idx;
      render();
      return;
    }
    var btn = e.target.closest('button');
    if (!btn || btn.disabled) return;
    var cardEl = btn.closest('.qb-card');
    if (!cardEl) return;
    var i = +cardEl.dataset.i;

    if (btn.dataset.move) {
      var j = i + (+btn.dataset.move);
      if (j < 0 || j >= questions.length) return;
      var tmp = questions[i]; questions[i] = questions[j]; questions[j] = tmp;
      open = j;
    } else if (btn.hasAttribute('data-dup')) {
      var copy = JSON.parse(JSON.stringify(questions[i]));
      copy.key = ''; copy.column = ''; copy.label = copy.label + ' (copy)';
      questions.splice(i + 1, 0, copy);
      open = i + 1;
    } else if (btn.hasAttribute('data-del')) {
      if (!confirm('Delete this question?')) return;
      questions.splice(i, 1);
      open = -1;
    } else {
      return;
    }
    markDirty();
    render();
  });

  document.querySelectorAll('[data-add]').forEach(function (b) {
    b.addEventListener('click', function () {
      var type = b.dataset.add;
      var q = { key: '', type: type, label: '', help: '', placeholder: '', required: type !== 'file',
                group: type === 'file' ? 'audience' : 'basic', column: '' };
      if (hasOptions(type)) q.options = DEFAULT_OPTIONS.slice();
      questions.push(q);
      open = questions.length - 1;
      markDirty();
      render(true);
      root.querySelector('.qb-card.is-open').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });

  // ---- save
  var form = document.getElementById('builderForm');
  form.addEventListener('submit', function (e) {
    var bad = -1;
    questions.forEach(function (q, i) {
      if (bad > -1) return;
      if (!String(q.label || '').trim()) bad = i;
      else if (hasOptions(q.type) && (q.options || []).filter(function (o) { return o.trim(); }).length < 2) bad = i;
    });
    if (bad > -1) {
      e.preventDefault();
      open = bad;
      render(true);
      alert('Question ' + (bad + 1) + ' needs ' + (String(questions[bad].label || '').trim() ? 'at least 2 options.' : 'a question text.'));
      return;
    }
    questions.forEach(function (q) { if (q.options) q.options = q.options.map(function (o) { return o.trim(); }).filter(Boolean); });
    document.getElementById('questionsJson').value = JSON.stringify(questions);
    dirty = false;
  });
  form.addEventListener('input', function (e) { if (!root.contains(e.target)) markDirty(); });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  render();
})();
