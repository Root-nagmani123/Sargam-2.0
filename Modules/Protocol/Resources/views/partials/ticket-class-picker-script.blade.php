<script>
  (function () {
    var classesByType = @json(config('protocol.ticket_classes', []));
    var otherValue = '__other__';

    function syncTicketClassMode(row) {
      var classSelect = row.querySelector('[data-ticket-class-select]');
      var otherInput = row.querySelector('[data-ticket-class-other]');
      if (!classSelect || !otherInput) return;

      var useOther = classSelect.value === otherValue;
      var fieldName = classSelect.dataset.fieldName;

      if (useOther) {
        classSelect.removeAttribute('name');
        otherInput.name = fieldName;
      } else {
        classSelect.name = fieldName;
        otherInput.removeAttribute('name');
      }

      otherInput.disabled = !useOther;
      otherInput.classList.toggle('d-none', !useOther);
    }

    function initializeTicketClassPicker(row, selectedClass) {
      var typeSelect = row && row.querySelector('[data-ticket-class-type-select]');
      var classSelect = row && row.querySelector('[data-ticket-class-select]');
      var otherInput = row && row.querySelector('[data-ticket-class-other]');
      if (!typeSelect || !classSelect || !otherInput) return;

      var savedClass = selectedClass === undefined
        ? (classSelect.dataset.selectedClass || '')
        : (selectedClass == null ? '' : String(selectedClass));
      var classes = classesByType[typeSelect.value] || [];

      classSelect.innerHTML = '';
      var placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = 'Select class';
      classSelect.appendChild(placeholder);

      classes.forEach(function (ticketClass) {
        var option = document.createElement('option');
        option.value = ticketClass;
        option.textContent = ticketClass;
        classSelect.appendChild(option);
      });

      var otherOption = document.createElement('option');
      otherOption.value = otherValue;
      otherOption.textContent = 'Other';
      classSelect.appendChild(otherOption);

      var isKnownClass = classes.indexOf(savedClass) !== -1;
      classSelect.value = isKnownClass ? savedClass : (savedClass ? otherValue : '');
      otherInput.value = isKnownClass ? '' : savedClass;
      syncTicketClassMode(row);
    }

    document.addEventListener('change', function (event) {
      var typeSelect = event.target.closest('[data-ticket-class-type-select]');
      if (typeSelect) {
        initializeTicketClassPicker(typeSelect.closest('[data-ticket-journey-row]'), '');
        return;
      }

      var classSelect = event.target.closest('[data-ticket-class-select]');
      if (classSelect) {
        syncTicketClassMode(classSelect.closest('[data-ticket-journey-row]'));
      }
    });

    document.querySelectorAll('[data-ticket-journey-row]').forEach(function (row) {
      initializeTicketClassPicker(row);
    });

    window.initializeTicketClassPicker = initializeTicketClassPicker;
  })();
</script>
