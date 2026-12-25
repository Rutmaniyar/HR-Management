(() => {
  const form = document.getElementById('feature-control-form');
  if (!form) return;
  const rows = new Map();
  form.querySelectorAll('[data-key]').forEach(row => {
    const {key, label, depends, enabled} = row.dataset;
    rows.set(key, {
      label, original: enabled === '1', dependencies: depends.split(',').filter(Boolean),
      input: row.querySelector('input[type="checkbox"]'),
      message: document.getElementById('impact-' + key)
    });
  });

  function preview() {
    const changes = [];
    const conflicts = [];
    const enabled = item => item.input ? item.input.checked : item.original;
    rows.forEach(item => {
      if (!item.input) return;
      const changed = enabled(item) !== item.original;
      const missing = item.dependencies.map(key => rows.get(key)).filter(dep => !enabled(dep));
      const error = enabled(item) && missing.length
        ? 'To keep ' + item.label + ' enabled, also enable ' + missing.map(dep => dep.label).join(', ') + '.'
        : '';
      if (error) conflicts.push(error);
      if (changed) changes.push((enabled(item) ? 'Enable ' : 'Disable ') + item.label);
      item.message.textContent = error || (changed ? 'Unsaved change' : '');
      item.message.classList.toggle('text-danger', Boolean(error));
      item.input.setCustomValidity(error);
      item.input.setAttribute('aria-invalid', String(Boolean(error)));
    });
    for (const id of ['feature-preview', 'feature-review']) {
      const summary = document.getElementById(id);
      summary.hidden = !changes.length && !conflicts.length;
      summary.classList.toggle('alert-warning', Boolean(conflicts.length));
      summary.classList.toggle('alert-info', !conflicts.length);
      summary.textContent = [changes.length ? 'Pending changes. ' + changes.join('. ') + '.' : '', ...conflicts].join(' ').trim();
    }
  }
  form.addEventListener('change', preview);
  form.addEventListener('reset', () => requestAnimationFrame(preview));
  window.addEventListener('pageshow', preview);
  preview();
})();
