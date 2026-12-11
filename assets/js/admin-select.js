(() => {
  const selector = 'select.input:not([multiple]):not([size])';
  const menu = document.createElement('div');
  menu.className = 'select-options';
  menu.id = 'adminSelectOptions';
  menu.setAttribute('role', 'listbox');
  menu.hidden = true;
  document.body.append(menu);
  const controls = new WeakMap();

  let current = null;
  let items = [];
  let active = -1;
  let search = '';
  let lastKey = 0;

  function close() {
    if (!current) return;
    current.trigger.setAttribute('aria-expanded', 'false');
    current.trigger.removeAttribute('aria-activedescendant');
    menu.hidden = true;
    current.sync();
    current = null;
  }

  function position() {
    if (!current) return;
    const { trigger } = current;
    const bounds = trigger.getBoundingClientRect();
    const above = bounds.top - 12;
    const below = window.innerHeight - bounds.bottom - 12;
    if (!trigger.isConnected || bounds.bottom <= 0 || bounds.top >= window.innerHeight) {
      close();
      return;
    }
    menu.style.width = bounds.width + 'px';
    menu.style.left = bounds.left + 'px';
    const desired = Math.min(menu.scrollHeight + 2, 200);
    const flip = below < desired && above > below;
    menu.style.maxHeight = Math.max(0, Math.min(desired, flip ? above : below)) + 'px';
    menu.style.top = (flip ? bounds.top - menu.offsetHeight - 6 : bounds.bottom + 6) + 'px';
  }

  function highlight(index) {
    items[active]?.classList.remove('is-highlighted');
    active = index;
    if (items[index]) {
      items[index].classList.add('is-highlighted');
      current.trigger.setAttribute('aria-activedescendant', items[index].id);
      items[index].scrollIntoView({ block: 'nearest' });
    }
  }

  function renderOptions(control) {
    const { select, trigger, searchable } = control;
    trigger.removeAttribute('aria-activedescendant');
    active = -1;
    let options = Array.from(select.options, (option, index) => ({ option, index }));
    if (searchable) {
      const query = trigger.value.trim().toLowerCase().replace(/^@/, '');
      options = options.filter(({ option }) => option.value && !option.hidden && !option.matches(':disabled')
        && (option.label + ' ' + (option.dataset.detail || '')).toLowerCase().includes(query)).slice(0, 5);
    }
    items = options.map(({ option, index }, row) => {
      const item = document.createElement('div');
      item.id = 'adminSelectOption' + index;
      item.dataset.index = row;
      item.dataset.optionIndex = index;
      item.textContent = option.label;
      if (searchable && option.dataset.detail) {
        const detail = document.createElement('small');
        detail.textContent = option.dataset.detail;
        item.append(detail);
      }
      item.hidden = option.hidden;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', String(option.selected));
      if (option.matches(':disabled')) item.setAttribute('aria-disabled', 'true');
      return item;
    });
    menu.replaceChildren(...items);
    if (searchable && !items.length) {
      const empty = document.createElement('div');
      empty.className = 'select-empty';
      empty.setAttribute('role', 'status');
      empty.textContent = 'No creators found';
      menu.append(empty);
    }
    position();
    if (current && searchable && trigger.value.trim() && items.length) highlight(0);
  }

  function open(control) {
    close();
    current = control;
    const { trigger, select, label, searchable } = control;
    search = '';
    if (searchable) trigger.value = '';
    menu.setAttribute('aria-label', label);
    menu.hidden = false;
    trigger.setAttribute('aria-expanded', 'true');
    renderOptions(control);
    if (current && !searchable) highlight(select.selectedIndex);
  }

  function available(item) {
    return item && !item.hidden && item.getAttribute('aria-disabled') !== 'true';
  }

  function choose(index) {
    if (!current || !available(items[index])) return;
    index = Number(items[index].dataset.optionIndex);
    const { select, sync } = current;
    const question = select.closest('.qb-card');
    close();
    if (index === select.selectedIndex) return;
    select.selectedIndex = index;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
    if (select.isConnected) {
      sync();
    } else if (question) {
      const builder = document.getElementById('builderForm');
      const card = builder.querySelector('.qb-card[data-i="' + CSS.escape(question.dataset.i) + '"]');
      const replacement = card?.querySelector('select[data-f="' + CSS.escape(select.dataset.f) + '"]');
      if (replacement) {
        enhance(replacement);
        controls.get(replacement).trigger.focus({ preventScroll: true });
      }
    }
  }

  function enhance(select) {
    if (controls.has(select)) return;
    const label = select.getAttribute('aria-label')
      || Array.from(select.labels, (element) => element.firstElementChild?.textContent.trim()).filter(Boolean).join(' ')
      || select.name.replaceAll('_', ' ')
      || 'Options';
    const wrapper = document.createElement('span');
    wrapper.className = 'select-picker';
    const searchable = select.hasAttribute('data-searchable');
    const trigger = document.createElement(searchable ? 'input' : 'button');
    trigger.type = searchable ? 'text' : 'button';
    if (searchable) {
      trigger.autocomplete = 'off';
      trigger.placeholder = 'Search creators…';
      trigger.setAttribute('aria-autocomplete', 'list');
    }
    trigger.className = 'input select-trigger';
    if (select.style.fontSize) trigger.style.fontSize = select.style.fontSize;
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-controls', menu.id);
    trigger.setAttribute('aria-expanded', 'false');
    select.before(wrapper);
    wrapper.append(select, trigger);
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    function sync() {
      const value = select.selectedOptions[0]?.label || '';
      if (searchable) trigger.value = select.value ? value : '';
      else trigger.textContent = value;
      trigger.disabled = select.matches(':disabled');
      trigger.setAttribute('aria-label', label + (value ? ': ' + value : ''));
    }

    const control = { select, trigger, label, sync, searchable };
    controls.set(select, control);
    sync();
    select.addEventListener('change', sync);
    select.addEventListener('focus', () => trigger.focus());
    trigger.addEventListener('blur', () => {
      if (current === control) close();
    });
    if (searchable) {
      trigger.addEventListener('focus', () => open(control));
      trigger.addEventListener('click', () => {
        if (current !== control) open(control);
      });
      trigger.addEventListener('input', () => {
        const value = trigger.value;
        if (current !== control) {
          open(control);
          trigger.value = value;
        }
        renderOptions(control);
      });
    } else trigger.addEventListener('click', () => {
      trigger.focus();
      if (current === control) close();
      else open(control);
    });
    trigger.addEventListener('keydown', (event) => {
      const { key } = event;
      const navigation = ['ArrowDown', 'ArrowUp'].includes(key) || (!searchable && ['Home', 'End'].includes(key));
      const typing = !searchable && key.length === 1 && key !== ' ' && !event.ctrlKey && !event.metaKey && !event.altKey;
      if (current !== control && (navigation || typing)) {
        open(control);
        if (!typing && key.startsWith('Arrow')) {
          event.preventDefault();
          return;
        }
      }
      if (current !== control) return;
      if (key === 'Escape') close();
      else if (key === 'Enter' || (!searchable && key === ' ')) choose(active);
      else if (navigation) {
        const backwards = key === 'ArrowUp' || key === 'End';
        const step = backwards ? -1 : 1;
        const boundary = backwards ? items.length - 1 : 0;
        let index = key === 'Home' || key === 'End' || active < 0 ? boundary : active + step;
        while (items[index] && !available(items[index])) index += step;
        if (items[index]) highlight(index);
      } else if (typing) {
        const now = Date.now();
        search = (now - lastKey < 600 ? search : '') + key.toLowerCase();
        lastKey = now;
        const match = items.findIndex((item) => available(item) && item.textContent.toLowerCase().startsWith(search));
        if (match >= 0) highlight(match);
      } else return;
      event.preventDefault();
    });
  }

  menu.addEventListener('mousedown', (event) => {
    if (event.target.closest('[role="option"]')) event.preventDefault();
  });
  menu.addEventListener('click', (event) => {
    const item = event.target.closest('[role="option"]');
    if (item) choose(Number(item.dataset.index));
  });
  window.addEventListener('resize', position);
  window.addEventListener('scroll', (event) => {
    if (event.target !== menu) position();
  }, true);
  window.addEventListener('pageshow', () => document.querySelectorAll(selector).forEach((select) => {
    controls.get(select)?.sync();
  }));

  document.querySelectorAll(selector).forEach(enhance);
  // The form builder replaces its question controls when a question changes.
  const builder = document.querySelector('#builderForm');
  if (builder) {
    new MutationObserver(() => builder.querySelectorAll(selector).forEach(enhance))
      .observe(builder, { childList: true, subtree: true });
  }
})();
