/* Recast onboarding — one question at a time (Typeform style). */
(function () {
  var form = document.getElementById('tf');
  if (!form) return;

  var steps = Array.prototype.slice.call(form.querySelectorAll('.tf-step'));
  var bar = document.getElementById('tfBar');
  var count = document.getElementById('tfCount');
  var prevBtn = document.getElementById('tfPrev');
  var nextBtn = document.getElementById('tfNext');
  var current = 0;
  var busy = false;

  function eligible(step) {
    return !step.hasAttribute('data-gambling')
      || form.querySelector('[name="a[deal_interest]"]:checked')?.value === 'Gambling deals in particular';
  }

  function show(index, back) {
    while (steps[index] && !eligible(steps[index])) index += back ? -1 : 1;
    if (index < 0 || index >= steps.length) return;
    steps[current].classList.remove('is-active', 'is-back');
    current = index;
    var step = steps[current];
    step.classList.add('is-active');
    step.classList.toggle('is-back', !!back);

    var visibleSteps = steps.filter(eligible);
    var questionCount = visibleSteps.length - 1;
    var progress = visibleSteps.indexOf(step);
    bar.style.width = (progress / questionCount * 100) + '%';
    count.textContent = current === 0 ? '' : progress + ' / ' + questionCount;
    var stepNumber = step.querySelector('.tf-num')?.firstChild;
    if (stepNumber) stepNumber.nodeValue = progress + ' ';
    prevBtn.disabled = current === 0;
    nextBtn.disabled = current === steps.length - 1;

    var focusEl = step.querySelector('.tf-input');
    if (focusEl) focusEl.focus({ preventScroll: true });
    else document.activeElement && document.activeElement.blur && document.activeElement.blur();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function setError(step, msg) {
    var box = step.querySelector('.tf-error');
    if (!box) return;
    box.querySelector('span').textContent = msg || '';
    box.classList.toggle('show', !!msg);
  }

  function validate(step) {
    var type = step.dataset.type;
    var required = step.dataset.required === '1';
    if (type === 'welcome' || !eligible(step)) return true;

    var ok = true, msg = '';
    if (type === 'text' || type === 'email' || type === 'textarea') {
      var v = step.querySelector('.tf-input').value.trim();
      if (required && !v) { ok = false; msg = 'Please fill this in.'; }
      else if (type === 'email' && v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { ok = false; msg = "That email doesn't look right."; }
    } else if (type === 'choice' || type === 'multi') {
      if (required && !step.querySelector('input:checked')) { ok = false; msg = type === 'multi' ? 'Please pick at least one.' : 'Please pick an option.'; }
    } else if (type === 'social') {
      var profiles = Array.from(step.querySelectorAll('[data-profile-row]')).map(function (row) {
        return [row.querySelector('select').value, row.querySelector('input').value.trim()];
      }).filter(function (pair) { return pair[0] || pair[1]; });
      if (!profiles.length || profiles.some(function (pair) { return !pair[0] || !/^@?[\p{L}\p{N}][\p{L}\p{N}_.-]{0,99}$/u.test(pair[1]); })) {
        ok = false; msg = 'Choose a platform and enter your handle for each profile.';
      }
    } else if (type === 'terms') {
      if (!step.querySelector('input[name="terms"]').checked) { ok = false; msg = 'Please accept the Terms & Conditions to continue.'; }
    } else if (type === 'file') {
      var input = step.querySelector('input[type=file]');
      var files = input.files || [];
      var drop = step.querySelector('.tf-drop');
      var max = parseInt(drop.dataset.maxFiles, 10) || 5, maxMb = parseInt(drop.dataset.maxMb, 10) || 8;
      if (files.length > max) { ok = false; msg = 'You can upload up to ' + max + ' files.'; }
      for (var i = 0; ok && i < files.length; i++) {
        if (files[i].size > maxMb * 1024 * 1024) { ok = false; msg = 'Each file must be under ' + maxMb + 'MB.'; }
      }
      if (required && !files.length) { ok = false; msg = 'Please upload at least one file.'; }
    }
    setError(step, ok ? '' : msg);
    return ok;
  }

  function next() {
    if (busy) return;
    var step = steps[current];
    if (!validate(step)) {
      var input = step.querySelector('.tf-input');
      input && input.focus();
      return;
    }
    if (current < steps.length - 1) show(current + 1);
  }

  function prev() { if (current > 0) show(current - 1, true); }

  // ---- buttons
  form.addEventListener('click', function (e) {
    if (e.target.closest('[data-next]')) { e.preventDefault(); next(); }
  });
  prevBtn.addEventListener('click', prev);
  nextBtn.addEventListener('click', next);

  // ---- choices
  steps.forEach(function (step) {
    var type = step.dataset.type;
    if (type === 'choice' || type === 'multi') {
      step.querySelectorAll('.tf-choice input').forEach(function (input) {
        input.addEventListener('change', function () {
          step.querySelectorAll('.tf-choice').forEach(function (l) {
            l.classList.toggle('is-checked', l.querySelector('input').checked);
          });
          setError(step, '');
          if (type === 'choice' && input.checked) {
            var label = input.closest('.tf-choice');
            label.classList.add('flash');
            busy = true;
            setTimeout(function () { label.classList.remove('flash'); busy = false; next(); }, 420);
          }
        });
      });
    }
    if (type === 'terms') {
      var cb = step.querySelector('input[name="terms"]');
      cb.addEventListener('change', function () {
        cb.closest('.tf-terms').classList.toggle('is-checked', cb.checked);
        if (cb.checked) setError(step, '');
      });
    }
    if (type === 'file') {
      var drop = step.querySelector('.tf-drop');
      var input = step.querySelector('input[type=file]');
      var list = step.querySelector('.tf-files');
      var render = function () {
        list.innerHTML = '';
        Array.prototype.forEach.call(input.files || [], function (f) {
          var li = document.createElement('li');
          li.textContent = f.name + ' (' + Math.max(1, Math.round(f.size / 1024)) + ' KB)';
          list.appendChild(li);
        });
        validate(step);
      };
      input.addEventListener('change', render);
      ['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); });
      });
      ['dragleave', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); });
      });
      drop.addEventListener('drop', function (e) {
        if (e.dataTransfer && e.dataTransfer.files.length) { input.files = e.dataTransfer.files; render(); }
      });
    }
    step.querySelectorAll('.tf-input').forEach(function (el) {
      el.addEventListener('input', function () { setError(step, ''); });
    });
  });

  form.querySelectorAll('[data-profiles]').forEach(function (area) {
    var rows = area.querySelector('[data-profile-rows]');
    var add = area.querySelector('[data-add-profile]');
    var nextIndex = rows.children.length;
    function sync() {
      add.disabled = rows.children.length >= 12;
      rows.querySelectorAll('[data-remove-profile]').forEach(function (button) {
        button.disabled = rows.children.length < 2;
      });
    }
    add.addEventListener('click', function () {
      var row = area.querySelector('template').content.cloneNode(true);
      row.querySelectorAll('[name]').forEach(function (input) {
        input.name = input.name.replace('INDEX', String(nextIndex));
      });
      rows.append(row);
      nextIndex++;
      sync();
      rows.lastElementChild.querySelector('select').focus();
    });
    rows.addEventListener('click', function (event) {
      var button = event.target.closest('[data-remove-profile]');
      if (!button) return;
      button.closest('[data-profile-row]').remove();
      sync();
      add.focus();
    });
    sync();
  });

  // ---- keyboard
  document.addEventListener('keydown', function (e) {
    var step = steps[current];
    var type = step.dataset.type;
    var tag = (e.target.tagName || '').toLowerCase();

    if (e.key === 'Enter') {
      if (tag === 'textarea' && !(e.ctrlKey || e.metaKey)) return; // newline
      if (tag === 'a' || tag === 'button' || tag === 'select') return;
      e.preventDefault();
      if (type === 'terms') { if (validate(step)) form.requestSubmit ? form.requestSubmit() : form.submit(); return; }
      next();
      return;
    }
    if ((type === 'choice' || type === 'multi') && tag !== 'input' && tag !== 'textarea' && !e.ctrlKey && !e.metaKey && !e.altKey) {
      var k = e.key.toUpperCase();
      if (/^[A-Z]$/.test(k)) {
        var idx = k.charCodeAt(0) - 65;
        var inputs = step.querySelectorAll('.tf-choice input');
        if (inputs[idx]) {
          inputs[idx].checked = type === 'multi' ? !inputs[idx].checked : true;
          inputs[idx].dispatchEvent(new Event('change'));
        }
      }
    }
  });

  // ---- submit
  form.addEventListener('submit', function (e) {
    for (var i = 1; i < steps.length; i++) {
      if (!validate(steps[i])) { e.preventDefault(); show(i); return; }
    }
    var btn = document.getElementById('tfSubmit');
    btn.disabled = true;
    btn.innerHTML = 'Submitting…';
  });

  show(parseInt(form.dataset.start || '0', 10) || 0);
})();
