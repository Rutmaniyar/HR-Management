document.querySelectorAll('label.form-label:not([for])').forEach(function (label, index) {
    var parent = label.parentElement;
    var control = parent ? parent.querySelector('input:not([type="hidden"]), select, textarea') : null;

    if (!control) {
        return;
    }

    if (!control.id) {
        var base = control.getAttribute('name') || label.textContent || 'field';
        control.id = 'install-' + base
            .replace(/[^a-z0-9_-]+/gi, '-')
            .replace(/^-|-$/g, '')
            .toLowerCase() + '-' + index;
    }

    label.setAttribute('for', control.id);
});
