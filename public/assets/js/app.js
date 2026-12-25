(function () {
  var appScript = document.currentScript;
  var serviceWorkerUrl = appScript && appScript.dataset.serviceWorker;
  function markBusy(form, submitter) {
    form.dataset.submitting = '1';
    form.setAttribute('aria-busy', 'true');
    if (submitter) {
      submitter.setAttribute('aria-disabled', 'true');
      submitter.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <span>Working\u2026</span>';
      if (form.hasAttribute('data-geo-form')) {
        submitter.textContent = 'Saving clock-in…';
      }
    }
  }

  if ('serviceWorker' in navigator && serviceWorkerUrl) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(serviceWorkerUrl).catch(function () {});
    });
  }

  document.querySelectorAll('form[method="post"]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      var submitter = event.submitter;
      var confirmation = submitter && submitter.getAttribute('data-confirm');
      if (confirmation && !window.confirm(confirmation)) {
        event.preventDefault();
        return;
      }
      if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
      }
      if (!form.checkValidity()) return;
      if (form.hasAttribute('data-geo-form') && form.dataset.geoDone !== '1') return;

      markBusy(form, submitter);
    });
  });

  document.querySelectorAll('[data-geo-form]').forEach(function (form) {
    var status = document.createElement('div');
    status.setAttribute('role', 'status');
    status.className = 'small geo-status';
    form.append(status);
    form.addEventListener('submit', function (event) {
      if (event.defaultPrevented) return;
      if (form.dataset.geoDone === '1') {
        return;
      }
      var required = form.dataset.geoForm === 'required';
      if (!navigator.geolocation) {
        if (required) {
          event.preventDefault();
          status.textContent = 'No clock-in saved. This device cannot provide location. Ask HR to record your time.';
        } else {
          markBusy(form, event.submitter);
        }
        return;
      }
      if (form.dataset.geoPending === '1') {
        event.preventDefault();
        return;
      }
      var submitter = event.submitter;
      event.preventDefault();
      form.dataset.geoPending = '1';
      status.textContent = 'Checking location…';
      navigator.geolocation.getCurrentPosition(function (position) {
        form.querySelector('[name="latitude"]').value = position.coords.latitude;
        form.querySelector('[name="longitude"]').value = position.coords.longitude;
        form.querySelector('[name="location_accuracy"]').value = position.coords.accuracy;
        status.textContent = '';
        form.dataset.geoDone = '1';
        markBusy(form, submitter);
        HTMLFormElement.prototype.submit.call(form);
      }, function (error) {
        status.textContent = '';
        if (required) {
          delete form.dataset.geoPending;
          status.textContent = error.code === 1
            ? 'No clock-in saved. Allow location in site settings and try again, or contact HR.'
            : 'No clock-in saved. Location unavailable. Try again or ask HR to record your time.';
          return;
        }
        form.dataset.geoDone = '1';
        markBusy(form, submitter);
        HTMLFormElement.prototype.submit.call(form);
      }, { enableHighAccuracy: true, timeout: 5000, maximumAge: 60000 });
    });
  });

  var focusTarget = document.querySelector('[data-focus-on-load]');
  if (focusTarget) {
    window.addEventListener('load', function () {
      focusTarget.focus();
    });
  }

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
    var label = control.labels && control.labels[0];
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

  document.querySelectorAll('[data-share-code-prefix]').forEach(function (input) {
    var prefix = input.dataset.shareCodePrefix;
    var feedback = document.getElementById(input.dataset.shareCodeError || '');
    var validate = function () {
      var clean = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 11);
      if (input.value !== clean) input.value = clean;
      var message = '';
      if (clean && clean.charAt(0) !== prefix) message = 'This share code must start with ' + prefix + '.';
      else if (clean && clean.length < 8) message = 'Enter 8-11 letters and numbers.';
      input.setCustomValidity(input.disabled ? '' : message);
      input.classList.toggle('is-invalid', !input.disabled && !!message);
      if (feedback) feedback.textContent = input.disabled ? '' : message;
      if (message && !input.disabled) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
    };
    input.addEventListener('input', validate);
  });

  document.querySelectorAll('[data-share-code-route]').forEach(function (select) {
    var form = select.closest('form');
    if (!form) return;
    var fields = form.querySelectorAll('[data-online-evidence]');
    var sync = function () {
      var online = select.value === 'online';
      fields.forEach(function (field) {
        field.disabled = !online;
        field.required = online;
        if (!online) {
          field.value = '';
          field.setCustomValidity('');
          field.classList.remove('is-invalid');
        }
      });
    };
    select.addEventListener('change', sync);
    sync();
  });

  document.querySelectorAll('[data-immigration-reason]').forEach(function (select) {
    var other = select.closest('form').querySelector('[data-immigration-other]');
    if (!other) return;
    var sync = function () {
      var required = select.value === 'OTHER';
      other.disabled = !required;
      other.required = required;
      if (!required) other.value = '';
    };
    select.addEventListener('change', sync);
    sync();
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
