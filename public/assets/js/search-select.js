(function () {
  var createLinks = {};
  try { createLinks = JSON.parse(document.body.dataset.selectCreateLinks || '{}'); } catch (error) { /* Native selects remain usable. */ }

  var params = new URLSearchParams(window.location.search);
  var draft = params.get('new_option');
  var target = window.location.hash ? document.getElementById(window.location.hash.slice(1)) : null;
  if (draft && target) {
    if (target.classList.contains('collapse')) {
      target.classList.add('show');
      document.querySelectorAll('[data-bs-target="#' + target.id + '"]').forEach(function (button) { button.setAttribute('aria-expanded', 'true'); });
    }
    var form = target.querySelector('form');
    var nameField = form && form.querySelector('[name="name"], [name="title"], [name="legal_name"]');
    if (nameField && !nameField.value) nameField.value = draft;
    var typeField = form && form.elements.namedItem('type');
    if (typeField && params.get('type')) typeField.value = params.get('type');
    window.requestAnimationFrame(function () { target.scrollIntoView({ block: 'start' }); });
  }

  function normal(text) {
    return String(text || '').normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().trim();
  }

  function labelFor(select) {
    return (select.labels && select.labels[0]) || select.parentElement.querySelector('label');
  }

  function createLink(href, query, label) {
    var url = new URL(href, window.location.href);
    url.searchParams.set('new_option', query);
    var link = document.createElement('a');
    link.className = 'search-select-add';
    link.href = url.toString();
    link.textContent = 'Add “' + query + '” in ' + label + ' setup';
    return link;
  }

  var openSelect = null;
  document.addEventListener('pointerdown', function (event) {
    if (openSelect && !openSelect.container.contains(event.target) && !openSelect.list.contains(event.target)) openSelect.close();
  });
  window.addEventListener('scroll', function () { if (openSelect) openSelect.position(); }, true);
  window.addEventListener('resize', function () { if (openSelect) openSelect.position(); });

  document.querySelectorAll('select').forEach(function (select, index) {
    var label = labelFor(select);
    var labelText = (label ? label.textContent : select.getAttribute('aria-label') || select.name || 'option').replace(/\s+/g, ' ').trim();
    if (!select.id) select.id = 'choice-' + index;

    if (select.multiple) {
      var filter = document.createElement('input');
      filter.type = 'search';
      filter.className = 'form-control form-control-sm select-multiple-search mb-2';
      filter.placeholder = 'Search ' + labelText.toLocaleLowerCase();
      filter.setAttribute('aria-label', 'Search ' + labelText);
      filter.setAttribute('aria-controls', select.id);
      filter.disabled = select.disabled;
      var message = document.createElement('div');
      message.className = 'form-text';
      message.setAttribute('role', 'status');
      select.before(filter);
      select.after(message);
      filter.addEventListener('input', function () {
        var count = 0;
        select.querySelectorAll('option').forEach(function (option) {
          option.hidden = !option.selected && !normal(option.textContent).includes(normal(filter.value));
          if (!option.hidden) count++;
        });
        message.replaceChildren();
        if (!count) {
          message.append(createLinks[select.name] ? 'No matching options. ' : 'No matching options. Choose an existing value.');
          if (filter.value.trim() && createLinks[select.name]) message.append(createLink(createLinks[select.name], filter.value.trim(), labelText));
        }
      });
      return;
    }

    var required = select.required;
    var container = document.createElement('div');
    container.className = 'search-select' + (select.classList.contains('w-auto') ? ' search-select-compact' : '');
    select.before(container);
    var input = document.createElement('input');
    input.type = 'text';
    input.inputMode = 'search';
    input.className = 'form-select search-select-input' + (select.classList.contains('form-select-sm') ? ' form-select-sm' : '') + (select.classList.contains('is-invalid') ? ' is-invalid' : '');
    input.id = select.id + '-search';
    input.autocomplete = 'off';
    input.required = required;
    input.disabled = select.disabled;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-label', labelText);
    var list = document.createElement('div');
    list.className = 'search-select-list';
    list.id = select.id + '-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', labelText + ' options');
    list.hidden = true;
    input.setAttribute('aria-controls', list.id);
    container.append(input, select);
    document.body.appendChild(list);
    if (label) label.htmlFor = input.id;
    select.required = false;
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.classList.add('search-select-native');
    if (select.form) select.form.classList.add('has-search-select');

    var active = 0;
    var rows = [];
    var lastValue = select.value;
    var typing = false;
    function selectedOption() { return select.selectedIndex < 0 ? null : select.options[select.selectedIndex]; }
    function options() { return Array.from(select.options).filter(function (option) { return !option.disabled; }); }
    function validate() {
      var selected = selectedOption();
      var invalid = (required && (!selected || !selected.value)) || (input.value.trim() !== '' && (!selected || normal(input.value) !== normal(selected.textContent)));
      input.setCustomValidity(invalid ? 'Choose an option from the list.' : '');
    }
    function sync() {
      var selected = selectedOption();
      input.value = selected ? selected.textContent.trim() : '';
      if (selected) lastValue = selected.value;
      validate();
    }
    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      if (openSelect && openSelect.container === container) openSelect = null;
    }
    function position() {
      if (list.hidden) return;
      var rect = input.getBoundingClientRect();
      list.style.left = rect.left + 'px';
      list.style.width = rect.width + 'px';
      var roomBelow = window.innerHeight - rect.bottom;
      var height = Math.min(280, list.scrollHeight);
      list.style.top = (roomBelow < height && rect.top > roomBelow ? Math.max(8, rect.top - height) : rect.bottom) + 'px';
    }
    function highlight() {
      rows.forEach(function (row, rowIndex) {
        row.classList.toggle('active', rowIndex === active);
        row.setAttribute('aria-selected', String(rowIndex === active));
      });
      if (rows[active]) {
        input.setAttribute('aria-activedescendant', rows[active].id);
        rows[active].scrollIntoView({ block: 'nearest' });
      } else input.removeAttribute('aria-activedescendant');
    }
    function choose(option) {
      select.value = option.value;
      select.dispatchEvent(new Event('change', { bubbles: true }));
      input.value = option.textContent.trim();
      lastValue = option.value;
      validate();
      close();
      input.focus();
    }
    function render(query) {
      if (openSelect && openSelect.container !== container) openSelect.close();
      openSelect = { container: container, list: list, close: close, position: position };
      list.replaceChildren();
      var term = normal(query);
      var matches = options().filter(function (option) { return !term || normal(option.textContent).includes(term) || normal(option.value).includes(term); });
      matches.sort(function (a, b) { return Number(!normal(a.textContent).startsWith(term)) - Number(!normal(b.textContent).startsWith(term)); });
      list.setAttribute('role', matches.length ? 'listbox' : 'group');
      rows = [];
      matches.slice(0, 50).forEach(function (option, rowIndex) {
        var row = document.createElement('div');
        row.className = 'search-select-option';
        row.id = list.id + '-option-' + rowIndex;
        row.setAttribute('role', 'option');
        row.dataset.value = option.value;
        row.textContent = option.textContent.trim();
        row.addEventListener('pointerdown', function (event) { event.preventDefault(); choose(option); });
        list.appendChild(row);
        rows.push(row);
      });
      if (!matches.length) {
        var empty = document.createElement('div');
        empty.className = 'search-select-empty';
        empty.textContent = createLinks[select.name] ? 'No matching options.' : 'No matching options. Choose an existing value.';
        list.appendChild(empty);
        if (term && createLinks[select.name]) list.appendChild(createLink(createLinks[select.name], input.value.trim(), labelText));
      } else if (matches.length > 50) {
        var more = document.createElement('div');
        more.className = 'search-select-empty';
        more.textContent = 'Type more to narrow the list.';
        list.appendChild(more);
      }
      active = 0;
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      highlight();
      position();
    }

    input.addEventListener('focus', function () { input.select(); render(''); });
    input.addEventListener('click', function () { if (list.hidden) render(''); });
    input.addEventListener('input', function () {
      var before = select.value;
      var exact = options().find(function (option) { return normal(option.textContent) === normal(input.value); });
      if (exact) select.value = exact.value;
      else if (!input.value.trim()) select.value = '';
      else select.selectedIndex = -1;
      if (before !== select.value) {
        typing = true;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        typing = false;
      }
      validate();
      render(input.value);
    });
    input.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (list.hidden) render('');
        if (rows.length) active = (active + (event.key === 'ArrowDown' ? 1 : -1) + rows.length) % rows.length;
        highlight();
      } else if (event.key === 'Enter' && !list.hidden && rows[active]) {
        event.preventDefault();
        var option = options().find(function (candidate) { return candidate.value === rows[active].dataset.value; });
        if (option) choose(option);
      } else if (!list.hidden && ((event.key === 'Tab' && !event.shiftKey) || event.key === 'Enter')) {
        var addLink = list.querySelector('.search-select-add');
        if (addLink) { event.preventDefault(); addLink.focus(); }
        else if (event.key === 'Tab') close();
      } else if (event.key === 'Escape') {
        event.preventDefault();
        var before = select.value;
        select.value = lastValue;
        if (before !== select.value) select.dispatchEvent(new Event('change', { bubbles: true }));
        sync();
        close();
      } else if (event.key === 'Tab') close();
    });
    list.addEventListener('focusout', function () {
      window.setTimeout(function () { if (!list.contains(document.activeElement) && document.activeElement !== input) close(); }, 0);
    });
    select.addEventListener('change', function () { if (!typing) sync(); });
    if (select.form) select.form.addEventListener('reset', function () { window.setTimeout(sync, 0); });
    sync();
  });
})();
