(function () {
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/public/service-worker.js').catch(function () {});
    });
  }

  document.querySelectorAll('[data-geo-form]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!navigator.geolocation || form.dataset.geoDone === '1') {
        return;
      }
      event.preventDefault();
      navigator.geolocation.getCurrentPosition(function (position) {
        form.querySelector('[name="latitude"]').value = position.coords.latitude;
        form.querySelector('[name="longitude"]').value = position.coords.longitude;
        form.querySelector('[name="location_accuracy"]').value = position.coords.accuracy;
        form.dataset.geoDone = '1';
        form.submit();
      }, function () {
        form.dataset.geoDone = '1';
        form.submit();
      }, { enableHighAccuracy: true, timeout: 5000, maximumAge: 60000 });
    });
  });

  if (window.bootstrap) {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
      new bootstrap.Tooltip(el);
    });
  }

  document.querySelectorAll('label.form-label:not([for])').forEach(function (label, index) {
    var parent = label.parentElement;
    if (!parent) return;
    var control = parent.querySelector('input:not([type="hidden"]), select, textarea');
    if (!control) return;
    if (!control.id) {
      var base = control.getAttribute('name') || label.textContent || 'field';
      control.id = 'field-' + base.replace(/[^a-z0-9_-]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() + '-' + index;
    }
    label.setAttribute('for', control.id);
  });

  document.querySelectorAll('input, select, textarea').forEach(function (control) {
    if (control.type === 'hidden' || control.hasAttribute('aria-label') || control.hasAttribute('aria-labelledby')) return;
    var label = null;
    if (control.id) {
      document.querySelectorAll('label[for]').forEach(function (candidate) {
        if (!label && candidate.htmlFor === control.id) {
          label = candidate;
        }
      });
    }
    if (!label) {
      var wrappingLabel = control.closest('label');
      if (wrappingLabel) label = wrappingLabel;
    }
    if (!label) {
      var name = control.getAttribute('name');
      if (name) {
        control.setAttribute('aria-label', name.replace(/[_-]+/g, ' '));
      }
    }
  });

  document.querySelectorAll('input').forEach(function (input) {
    if (input.hasAttribute('autocomplete')) return;
    var name = (input.getAttribute('name') || '').toLowerCase();
    var type = (input.getAttribute('type') || 'text').toLowerCase();
    var autocomplete = {
      email: 'email',
      company_email: 'email',
      personal_email: 'email',
      work_email: 'email',
      current_password: 'current-password',
      password: type === 'password' ? 'new-password' : '',
      password_confirmation: 'new-password',
      name: 'name',
      legal_name: 'name',
      company_name: 'organization',
      address_line1: 'address-line1',
      address_line2: 'address-line2',
      city: 'address-level2',
      state_county: 'address-level1',
      postcode: 'postal-code',
      country: 'country-name'
    }[name];
    if (autocomplete) {
      input.setAttribute('autocomplete', autocomplete);
    }
  });

  document.querySelectorAll('[data-marital-status]').forEach(function (select) {
    var form = select.closest('form');
    if (!form) return;
    var details = form.querySelector('[data-married-details]');
    if (!details) return;
    var syncMarriedDetails = function () {
      var married = select.value === 'Married or in a civil partnership';
      details.classList.toggle('d-none', !married);
      details.querySelectorAll('input, textarea, select').forEach(function (field) {
        if (!married) field.value = '';
      });
    };
    select.addEventListener('change', syncMarriedDetails);
    syncMarriedDetails();
  });

  document.querySelectorAll('.table').forEach(function (table) {
    if (!table.querySelector('caption') && !table.hasAttribute('aria-label') && !table.hasAttribute('aria-labelledby')) {
      var section = table.closest('section');
      var heading = section ? section.querySelector('h1, h2, h3') : null;
      if (heading && heading.textContent.trim()) {
        table.setAttribute('aria-label', heading.textContent.trim());
      }
    }
    table.querySelectorAll('thead th').forEach(function (th) {
      if (!th.hasAttribute('scope')) {
        th.setAttribute('scope', 'col');
      }
    });
    var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
      return th.textContent.trim();
    });
    if (!headers.length) return;
    table.setAttribute('data-responsive-table', 'true');
    table.querySelectorAll('tbody tr').forEach(function (row) {
      row.querySelectorAll('td').forEach(function (cell, index) {
        if (headers[index]) {
          cell.setAttribute('data-label', headers[index]);
        }
      });
    });
  });

  var hash = window.location.hash;
  if (hash && window.bootstrap) {
    var safeHash = hash.replace(/["\\]/g, '');
    var trigger = document.querySelector('[data-bs-toggle="tab"][data-bs-target="' + safeHash + '"], [data-bs-toggle="pill"][data-bs-target="' + safeHash + '"]');
    if (trigger) {
      new bootstrap.Tab(trigger).show();
    }
  }

  document.querySelectorAll('[data-bs-toggle="tab"], [data-bs-toggle="pill"]').forEach(function (tab) {
    tab.addEventListener('shown.bs.tab', function (event) {
      var target = event.target.getAttribute('data-bs-target');
      if (target && history.replaceState) {
        history.replaceState(null, '', target);
      }
    });
  });
})();
