document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('assistant-coordinators-container');
    const addBtn = document.getElementById('add-coordinator');
    const coordinatorSelect = document.querySelector('select[name="coursecoordinator"]');
    const rowTemplate = container ? container.querySelector('.assistant-coordinator-row')?.cloneNode(true) : null;
    if (rowTemplate) {
        rowTemplate.querySelectorAll('#add-coordinator, .programme-coord-btn--add').forEach(function (btn) {
            btn.remove();
        });
    }
    const choicesInstances = new WeakMap();
    let isUpdating = false; // Flag to prevent infinite loops
    let updateTimeout = null; // For debouncing

    const choicesClassNames = {
        containerOuter: ['choices', 'w-100'],
        containerInner: ['choices__inner', 'form-select', 'shadow-sm'],
        input: ['choices__input', 'form-control', 'form-control-sm', 'border-0', 'shadow-none', 'my-1'],
        inputCloned: ['choices__input--cloned'],
        list: ['choices__list'],
        listItems: ['choices__list--multiple'],
        listSingle: ['choices__list--single'],
        listDropdown: ['choices__list--dropdown', 'dropdown-menu', 'mt-1', 'p-0', 'shadow-sm', 'w-100'],
        item: ['choices__item', 'dropdown-item', 'rounded-0'],
        itemSelectable: ['choices__item--selectable'],
        itemDisabled: ['choices__item--disabled', 'disabled'],
        itemChoice: ['choices__item--choice'],
        description: ['choices__description', 'small', 'text-muted'],
        placeholder: ['choices__placeholder', 'text-muted', 'opacity-75'],
        group: ['choices__group'],
        groupHeading: ['choices__heading', 'dropdown-header', 'text-uppercase', 'small'],
        button: ['choices__button'],
        activeState: ['is-active'],
        focusState: ['is-focused'],
        openState: ['is-open'],
        disabledState: ['is-disabled'],
        highlightedState: ['is-highlighted', 'active'],
        flippedState: ['is-flipped'],
        loadingState: ['is-loading'],
        invalidState: ['is-invalid'],
        notice: ['choices__notice', 'dropdown-item-text', 'text-muted', 'small', 'py-2'],
        addChoice: ['choices__item--selectable', 'add-choice'],
        noResults: ['has-no-results'],
        noChoices: ['has-no-choices']
    };

    function getPlaceholder(selectEl) {
        if (selectEl.name === 'coursecoordinator') {
            return 'Search and select coordinator...';
        }
        if (selectEl.name === 'assistantcoursecoordinator[]') {
            return 'Search and select associate course coordinator...';
        }
        return selectEl.getAttribute('placeholder') || 'Search and select...';
    }

    function initChoicesForSelect(selectEl) {
        if (!selectEl || typeof Choices === 'undefined') {
            return;
        }
        if (choicesInstances.has(selectEl)) {
            choicesInstances.get(selectEl).destroy();
            choicesInstances.delete(selectEl);
        }

        const instance = new Choices(selectEl, {
            searchEnabled: true,
            shouldSort: false,
            itemSelectText: '',
            allowHTML: false,
            searchPlaceholderValue: getPlaceholder(selectEl),
            classNames: choicesClassNames
        });

        choicesInstances.set(selectEl, instance);
    }

    function initAllDropdownChoices(scope) {
        if (typeof Choices === 'undefined') {
            return;
        }
        const root = scope || document;
        const selects = root.querySelectorAll('select.searchable-dropdown');
        selects.forEach(function (selectEl) {
            initChoicesForSelect(selectEl);
        });
    }

    // Debounced update function to prevent excessive calls
    function debounceUpdateOptions() {
        if (updateTimeout) {
            clearTimeout(updateTimeout);
        }
        updateTimeout = setTimeout(function() {
            updateAssistantOptionsNow();
        }, 150);
    }

    function updateAssistantOptionsNow() {
        if (!container || isUpdating) {
            return;
        }
        
        isUpdating = true;

        const assistantSelects = container.querySelectorAll('select[name="assistantcoursecoordinator[]"]');
        const coordinatorValue = coordinatorSelect ? coordinatorSelect.value : '';

        const selectedAssistantValues = Array.from(assistantSelects)
            .map(function (sel) { return sel.value; })
            .filter(function (value) { return value !== null && value !== ''; });

        assistantSelects.forEach(function (selectEl) {
            const selfValue = selectEl.value;
            const toDisable = new Set(selectedAssistantValues.filter(function (value) { return value !== selfValue; }));

            if (coordinatorValue) {
                toDisable.add(coordinatorValue);
            }

            // Disable options in the native select element
            Array.from(selectEl.options).forEach(function (optionEl) {
                if (!optionEl.value) {
                    optionEl.disabled = false;
                    return;
                }
                optionEl.disabled = toDisable.has(optionEl.value);
            });

            // Check if current value should be cleared
            if (selfValue && toDisable.has(selfValue)) {
                const instance = choicesInstances.get(selectEl);
                if (instance) {
                    instance.setChoiceByValue('');
                }
            }
        });
        
        isUpdating = false;
    }

    // Wrapper for backward compatibility
    function updateAssistantOptions() {
        debounceUpdateOptions();
    }

    function moveAddButtonToLastRow() {
        if (!addBtn || !container) {
            return;
        }
        const rows = container.querySelectorAll('.assistant-coordinator-row');
        if (!rows.length) {
            return;
        }
        const actions = rows[rows.length - 1].querySelector('.programme-coord-actions');
        if (actions) {
            actions.appendChild(addBtn);
        }
    }

    initAllDropdownChoices(document);

    if (container && addBtn && rowTemplate) {
        moveAddButtonToLastRow();
        let coordinatorIndex = container.querySelectorAll('.assistant-coordinator-row').length || 1;

        addBtn.addEventListener('click', function () {
            const newRow = rowTemplate.cloneNode(true);
            newRow.setAttribute('data-index', coordinatorIndex);

            const assistantSelect = newRow.querySelector('select[name="assistantcoursecoordinator[]"]');
            const roleSelect = newRow.querySelector('select[name="assistant_coordinator_role[]"]');

            if (assistantSelect) {
                assistantSelect.value = '';
                assistantSelect.id = 'assistant_coordinator_' + coordinatorIndex;
            }
            if (roleSelect) {
                roleSelect.value = '';
            }

            container.appendChild(newRow);
            coordinatorIndex += 1;

            initAllDropdownChoices(newRow);
            moveAddButtonToLastRow();
            debounceUpdateOptions();
        });

        document.addEventListener('click', function (event) {
            const removeBtn = event.target.closest('.remove-coordinator');
            if (!removeBtn) {
                return;
            }

            const row = removeBtn.closest('.assistant-coordinator-row');
            if (!row) {
                return;
            }

            if (container.children.length > 1) {
                const rowSelects = row.querySelectorAll('select.searchable-dropdown');
                rowSelects.forEach(function (selectEl) {
                    const instance = choicesInstances.get(selectEl);
                    if (instance) {
                        instance.destroy();
                        choicesInstances.delete(selectEl);
                    }
                });
                row.remove();
                moveAddButtonToLastRow();
                debounceUpdateOptions();
            } else {
                alert('At least one associate course coordinator is required.');
            }
        });

        document.addEventListener('change', function (event) {
            if (!isUpdating && event.target && event.target.matches('select[name="assistantcoursecoordinator[]"]')) {
                debounceUpdateOptions();
            }
        });
    }

    if (coordinatorSelect) {
        coordinatorSelect.addEventListener('change', function () {
            if (!isUpdating) {
                debounceUpdateOptions();
            }
        });
    }

    // Initialize options after Choices.js is ready
    setTimeout(function() {
        updateAssistantOptionsNow();
    }, 200);

    const startDateInput = document.querySelector('input[name="startdate"]');
    const endDateInput = document.querySelector('input[name="enddate"]');
    const form = document.querySelector('form[action*="programme.store"]');

    function updateEndDateMin() {
        if (startDateInput && endDateInput) {
            const startDateValue = startDateInput.value;
            if (startDateValue) {
                const startDate = new Date(startDateValue);
                startDate.setDate(startDate.getDate() + 1);
                const minDate = startDate.toISOString().split('T')[0];
                endDateInput.setAttribute('min', minDate);

                if (endDateInput.value && endDateInput.value <= startDateValue) {
                    endDateInput.value = '';
                    endDateInput.setCustomValidity('The end date must be greater than the start date.');
                } else {
                    endDateInput.setCustomValidity('');
                }
            } else {
                endDateInput.removeAttribute('min');
            }
        }
    }

    function validateDates() {
        if (startDateInput && endDateInput && startDateInput.value && endDateInput.value) {
            const startDate = new Date(startDateInput.value);
            const endDate = new Date(endDateInput.value);

            if (endDate <= startDate) {
                endDateInput.setCustomValidity('The end date must be greater than the start date.');
                return false;
            }
            endDateInput.setCustomValidity('');
            return true;
        }
        return true;
    }

    if (startDateInput) {
        startDateInput.addEventListener('change', function () {
            updateEndDateMin();
            validateDates();
        });

        startDateInput.addEventListener('input', function () {
            updateEndDateMin();
        });
    }

    if (endDateInput) {
        endDateInput.addEventListener('change', function () {
            validateDates();
        });

        endDateInput.addEventListener('input', function () {
            validateDates();
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            // Validate supporting section (Choices.js hides native select, so can't use required attr)
            const supportingSelect = form.querySelector('select[name="supportingsection"]');
            if (supportingSelect && !supportingSelect.value) {
                event.preventDefault();
                // Highlight the Choices.js wrapper
                const choicesWrapper = supportingSelect.closest('.choices') || supportingSelect.parentElement;
                if (choicesWrapper) {
                    choicesWrapper.classList.add('is-invalid');
                }
                // Show or update error message
                let errSpan = form.querySelector('.supporting-section-error');
                if (!errSpan) {
                    errSpan = document.createElement('span');
                    errSpan.className = 'text-danger small supporting-section-error';
                    (choicesWrapper || supportingSelect).insertAdjacentElement('afterend', errSpan);
                }
                errSpan.textContent = 'The supporting section is required.';
                (choicesWrapper || supportingSelect).scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            // Validate each assistant coordinator select
            const assistantSelects = form.querySelectorAll('select[name="assistantcoursecoordinator[]"]');
            for (let i = 0; i < assistantSelects.length; i++) {
                if (!assistantSelects[i].value) {
                    event.preventDefault();
                    const wrapper = assistantSelects[i].closest('.choices') || assistantSelects[i].parentElement;
                    if (wrapper) wrapper.classList.add('is-invalid');
                    let errSpan = wrapper ? wrapper.parentElement.querySelector('.assistant-coord-error') : null;
                    if (!errSpan) {
                        errSpan = document.createElement('span');
                        errSpan.className = 'text-danger small assistant-coord-error';
                        (wrapper || assistantSelects[i]).insertAdjacentElement('afterend', errSpan);
                    }
                    errSpan.textContent = 'Each associate course coordinator is required.';
                    (wrapper || assistantSelects[i]).scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return false;
                }
            }

            if (!validateDates()) {
                event.preventDefault();
                endDateInput.focus();
                if (!endDateInput.reportValidity) {
                    alert('The end date must be greater than the start date.');
                }
                return false;
            }
            return true;
        });
    }

    // Clear supporting section error when user picks a value
    const supportingSelectEl = document.querySelector('select[name="supportingsection"]');
    if (supportingSelectEl) {
        supportingSelectEl.addEventListener('change', function () {
            const choicesWrapper = supportingSelectEl.closest('.choices') || supportingSelectEl.parentElement;
            if (choicesWrapper) choicesWrapper.classList.remove('is-invalid');
            const errSpan = document.querySelector('.supporting-section-error');
            if (errSpan) errSpan.textContent = '';
        });
    }

    // Clear assistant coordinator errors when user picks a value
    document.addEventListener('change', function (event) {
        if (event.target && event.target.matches('select[name="assistantcoursecoordinator[]"]')) {
            const wrapper = event.target.closest('.choices') || event.target.parentElement;
            if (wrapper) wrapper.classList.remove('is-invalid');
            const errSpan = wrapper ? wrapper.parentElement.querySelector('.assistant-coord-error') : null;
            if (errSpan) errSpan.textContent = '';
        }
    });

    updateEndDateMin();
});


