document.querySelectorAll('[data-tag-picker]').forEach((field) => {
  const input = field.querySelector('[role="combobox"]');
  const list = field.querySelector('[role="listbox"]');
  const options = Array.from(list.querySelectorAll('[role="option"]'));
  let matches = [];
  let active = -1;

  function highlight(index) {
    matches[active]?.setAttribute('aria-selected', 'false');
    active = index;
    const option = matches[active];
    if (option) {
      option.setAttribute('aria-selected', 'true');
      input.setAttribute('aria-activedescendant', option.id);
      option.scrollIntoView({ block: 'nearest' });
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  }

  function close() {
    highlight(-1);
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
  }

  function show() {
    highlight(-1);
    const parts = input.value.toLowerCase().split(',').map((part) => part.trim());
    const query = parts.pop();
    matches = options.filter((option) => {
      const tag = option.textContent.toLowerCase();
      option.hidden = !tag.includes(query) || parts.includes(tag);
      return !option.hidden;
    });
    list.hidden = matches.length === 0;
    input.setAttribute('aria-expanded', String(!list.hidden));
    const bounds = input.getBoundingClientRect();
    const below = window.innerHeight - bounds.bottom;
    list.classList.toggle('above', below < list.offsetHeight + 6 && bounds.top > below);
    list.scrollTop = 0;
  }

  function choose(option) {
    const parts = input.value.split(',');
    parts.pop();
    parts.push(option.textContent);
    input.value = parts.map((part) => part.trim()).filter(Boolean).join(', ');
    close();
  }

  input.addEventListener('focus', show);
  input.addEventListener('click', show);
  input.addEventListener('input', show);
  input.addEventListener('blur', close);
  input.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      if (list.hidden) show();
      if (!matches.length) return;
      event.preventDefault();
      const last = matches.length - 1;
      highlight(event.key === 'ArrowDown' ? (active + 1) % matches.length : active <= 0 ? last : active - 1);
    } else if (event.key === 'Enter' && matches[active]) {
      event.preventDefault();
      choose(matches[active]);
    } else if (event.key === 'Escape' && !list.hidden) {
      event.preventDefault();
      close();
    }
  });
  list.addEventListener('mousedown', (event) => event.preventDefault());
  list.addEventListener('click', (event) => {
    const option = event.target.closest('[role="option"]');
    if (option) choose(option);
  });
});
