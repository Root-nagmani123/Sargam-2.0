/*
 * Shows Laravel validation errors (the 422 JSON `{ errors: { field: [msg] } }`)
 * under the matching fields of a form, in the design system's style:
 * .is-invalid + aria-invalid on the control, a .ds-field-error message linked
 * with aria-describedby, focus on the first invalid field.
 *
 *   if (res.status === 422) {
 *       if (!SargamForm.showResponseErrors(form, await res.text())) { ...fallback... }
 *   }
 */
(function () {
    'use strict';

    function controlFor(form, field) {
        // "items.0.qty" (Laravel) -> items[0][qty] (HTML)
        var html = field.replace(/\.(\w+)/g, '[$1]');
        return form.querySelector('[name="' + html + '"]') || form.querySelector('[name="' + html + '[]"]');
    }

    function clearErrors(form) {
        form.querySelectorAll('.ds-field-error[data-sargam-error]').forEach(function (el) { el.remove(); });
        form.querySelectorAll('[data-sargam-invalid]').forEach(function (el) {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
            el.removeAttribute('data-sargam-invalid');
            var by = (el.getAttribute('aria-describedby') || '').split(' ')
                .filter(function (id) { return id && id.indexOf('-sargam-error') === -1; }).join(' ');
            if (by) el.setAttribute('aria-describedby', by); else el.removeAttribute('aria-describedby');
        });
        var summary = form.querySelector('[data-sargam-error-summary]');
        if (summary) summary.remove();
    }

    function showErrors(form, errors) {
        clearErrors(form);
        var first = null, orphans = [];
        Object.keys(errors || {}).forEach(function (field, i) {
            var msg = [].concat(errors[field])[0];
            var el = controlFor(form, field);
            if (!el) { orphans.push(msg); return; }
            var id = (el.id || ('f' + i)) + '-sargam-error';
            var note = document.createElement('div');
            note.className = 'ds-field-error';
            note.id = id;
            note.setAttribute('role', 'alert');
            note.setAttribute('data-sargam-error', '');
            note.textContent = msg;
            // Put the note after whatever the user sees: the whole radio/checkbox group,
            // or the widget Choices / Select2 / TomSelect draws in place of the control.
            var anchor = el;
            if (el.type === 'radio' || el.type === 'checkbox') {
                anchor = el.closest('[role="radiogroup"], fieldset') || el.closest('.form-check') || el;
            } else if (el.closest('.choices')) {
                anchor = el.closest('.choices');
            } else if (el.nextElementSibling && /select2|ts-wrapper/.test(el.nextElementSibling.className)) {
                anchor = el.nextElementSibling;
            }
            anchor.insertAdjacentElement('afterend', note);
            el.classList.add('is-invalid');
            el.setAttribute('aria-invalid', 'true');
            el.setAttribute('data-sargam-invalid', '');
            el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + id).trim());
            if (!first) first = el;
        });
        if (orphans.length) {
            // Errors for fields the form does not show go in one summary at the top.
            var box = document.createElement('div');
            box.className = 'alert alert-danger';
            box.setAttribute('role', 'alert');
            box.setAttribute('data-sargam-error-summary', '');
            box.textContent = orphans.join(' ');
            // A <form> wrapping a whole modal would put it above the header.
            (form.querySelector('.modal-body') || form).insertAdjacentElement('afterbegin', box);
        }
        if (first) first.focus();
        return true;
    }

    // Returns false when the body is not Laravel's validation JSON (e.g. an HTML
    // form re-rendered by the server), so the caller can fall back.
    function showResponseErrors(form, body) {
        var data;
        try { data = typeof body === 'string' ? JSON.parse(body) : body; } catch (e) { return false; }
        if (!data || !data.errors) return false;
        return showErrors(form, data.errors);
    }

    window.SargamForm = { showErrors: showErrors, showResponseErrors: showResponseErrors, clearErrors: clearErrors };
})();
