(() => {
  'use strict';
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const search = document.querySelector('.quick-find');
  if (search) {
    const input = search.querySelector('input');
    const button = search.querySelector('button');
    const mobile = matchMedia('(max-width: 767px)');
    const setOpen = open => {
      search.classList.toggle('expanded', open);
      input.hidden = mobile.matches && !open;
      button.setAttribute('aria-expanded', String(!input.hidden));
      if (open) input.focus();
    };
    setOpen(false);
    mobile.addEventListener('change', () => setOpen(false));
    search.addEventListener('submit', event => {
      if (input.hidden) {
        event.preventDefault();
        setOpen(true);
      }
    });
    search.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        event.preventDefault();
        input.value = '';
        setOpen(false);
        button.focus();
      }
    });
    document.addEventListener('pointerdown', event => {
      if (!search.contains(event.target)) setOpen(false);
    });
    search.addEventListener('focusout', event => {
      if (event.relatedTarget && !search.contains(event.relatedTarget)) setOpen(false);
    });
  }

  document.querySelectorAll('.nav[role="tablist"]').forEach(list => {
    const place = (animate = false) => {
      const tab = list.querySelector('[aria-selected="true"]');
      if (!tab || !tab.offsetWidth) return;
      const forward = tab.offsetLeft > parseFloat(list.style.getPropertyValue('--tab-start') || 0);
      list.classList.toggle('gliding', animate && !reduced.matches);
      list.classList.toggle('forward', forward);
      list.style.setProperty('--tab-start', tab.offsetLeft + 'px');
      list.style.setProperty('--tab-end', (list.clientWidth - tab.offsetLeft - tab.offsetWidth) + 'px');
      list.style.setProperty('--tab-top', tab.offsetTop + 'px');
      list.style.setProperty('--tab-height', tab.offsetHeight + 'px');
      list.classList.add('tab-strip');
    };
    list.addEventListener('shown.bs.tab', event => {
      place(true);
      event.target.scrollIntoView({block: 'nearest', inline: 'nearest'});
    });
    new ResizeObserver(() => place()).observe(list);
    place();
  });

  // Keep the original POST form and its native confirmation as a no-dialog fallback.
  if (!window.HTMLDialogElement || !HTMLDialogElement.prototype.showModal) return;
  const modal = document.createElement('dialog');
  modal.className = 'remove-dialog';
  modal.setAttribute('aria-labelledby', 'remove-title');
  modal.setAttribute('aria-describedby', 'remove-copy');
  modal.innerHTML = '<h2 class="h5" id="remove-title">Delete document?</h2>' +
    '<p id="remove-copy"></p><div class="d-flex gap-2 flex-wrap">' +
    '<button type="button" autofocus class="btn btn-outline-secondary">Cancel</button>' +
    '<button type="button" class="btn btn-danger hold">Hold for 1 second</button></div>' +
    '<button type="button" class="btn btn-link mt-2 px-0">Confirm without holding</button>' +
    '<div class="small" role="status"></div>';
  const [cancel, hold, alternate] = modal.querySelectorAll('button');
  const message = modal.querySelector('[role="status"]');
  let trigger, active = null, timer, ready = false;
  function stop() {
    clearTimeout(timer);
    active = null;
    ready = false;
    hold.classList.remove('holding');
    hold.textContent = 'Hold for 1 second';
    message.textContent = '';
  }
  function submit() {
    if (!modal.open || !trigger) return;
    const source = trigger;
    trigger = null;
    modal.close();
    const question = source.dataset.confirm;
    delete source.dataset.confirm;
    try { source.form.requestSubmit(source); }
    finally { source.dataset.confirm = question; }
  }
  document.querySelectorAll('[data-hold-delete]').forEach(button => {
    button.addEventListener('click', event => {
      event.preventDefault();
      trigger = button;
      if (!modal.isConnected) document.body.append(modal);
      modal.querySelector('p').textContent = button.dataset.confirm;
      stop();
      modal.showModal();
    });
  });
  cancel.onclick = () => modal.close();
  modal.onclose = stop;
  modal.oncancel = stop;
  window.addEventListener('blur', stop);
  document.addEventListener('visibilitychange', stop);
  alternate.onclick = () => {
    stop();
    if (window.confirm(trigger.dataset.confirm)) submit();
  };
  hold.onpointerdown = event => {
    if (event.button !== 0 || !event.isPrimary || active !== null) return;
    active = event.pointerId;
    hold.setPointerCapture(active);
    hold.classList.add('holding');
    message.textContent = 'Release early to cancel.';
    timer = setTimeout(() => {
      ready = true;
      hold.textContent = 'Release to delete';
      message.textContent = 'Move outside the button to cancel.';
    }, 1000);
  };
  const inside = event => {
    const r = hold.getBoundingClientRect();
    return event.clientX >= r.left && event.clientX <= r.right && event.clientY >= r.top && event.clientY <= r.bottom;
  };
  hold.onpointermove = event => {
    if (event.pointerId === active && !inside(event)) stop();
  };
  hold.onpointerup = event => {
    if (event.pointerId === active && ready && inside(event)) submit();
    stop();
  };
  hold.oncontextmenu = event => event.preventDefault();
  hold.onlostpointercapture = hold.onpointercancel = stop;
  hold.onclick = event => { if (!event.detail) alternate.click(); };
})();
