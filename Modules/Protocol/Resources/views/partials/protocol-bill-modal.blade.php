@php($editable = $editable ?? false)
<div class="modal fade" id="protocolBillModal" tabindex="-1" aria-labelledby="protocolBillModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content protocol-modal">
      @if ($editable)
        <form id="protocolBillForm" method="POST">
          @csrf
      @endif
        <div class="modal-header">
          <h5 class="modal-title" id="protocolBillModalTitle">Bill</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="protocolBillError" class="alert alert-danger d-none" role="alert"></div>
          <div id="protocolBillLoading" class="text-muted">Loading bill details…</div>

          <div id="protocolVehicleBillFields" class="d-none">
            @if ($editable)
              <div class="mb-3">
                <label for="billVehicleTotalKmInput" class="form-label">Total distance (km)</label>
                <input id="billVehicleTotalKmInput" name="total_km" type="number" min="0.01" step="0.01" class="form-control">
                <div class="invalid-feedback" data-bill-error-for="total_km"></div>
              </div>
              <div class="mb-3" id="billVehicleRatePerKmField">
                <label for="billRatePerKm" class="form-label">Price per km (₹)</label>
                <input id="billRatePerKm" name="rate_per_km" type="number" min="0.01" step="0.01" class="form-control">
                <div class="invalid-feedback" data-bill-error-for="rate_per_km"></div>
              </div>
              <div class="mb-3 d-none" id="billVehicleDailyAmountField">
                <label for="billDailyAmount" class="form-label">Total price (INR)</label>
                <input id="billDailyAmount" name="total_amount" type="number" min="0" step="0.01" class="form-control">
                <div class="invalid-feedback" data-bill-error-for="total_amount"></div>
              </div>
            @else
              <dl class="row mb-3">
                <dt class="col-sm-6 text-muted" id="billRatePerKmLabel">Price per km</dt><dd class="col-sm-6 fw-semibold" id="billRatePerKmDetail">—</dd>
              </dl>
            @endif
            <div class="d-flex justify-content-between border-top pt-3">
              <span>Total distance</span><strong id="billTotalKm">—</strong>
            </div>
          </div>

          <div id="protocolGuestHouseBillFields" class="d-none">
            @if ($editable)
              <dl class="row mb-3">
                <dt class="col-sm-6 text-muted">Main guest</dt><dd class="col-sm-6 fw-semibold" id="billMainGuestName">—</dd>
                <dt class="col-sm-6 text-muted">Guest mobile</dt><dd class="col-sm-6 fw-semibold" id="billMainGuestMobile">—</dd>
                <dt class="col-sm-6 text-muted">Guest house</dt><dd class="col-sm-6 fw-semibold" id="billGuestHouseName">—</dd>
                <dt class="col-sm-6 text-muted">Caretaker</dt><dd class="col-sm-6 fw-semibold" id="billCaretakerName">—</dd>
                <dt class="col-sm-6 text-muted">Caretaker mobile</dt><dd class="col-sm-6 fw-semibold" id="billCaretakerMobile">—</dd>
                <dt class="col-sm-6 text-muted">Assigned rooms</dt><dd class="col-sm-6 fw-semibold" id="billAssignedRoomNumbers">—</dd>
                <dt class="col-sm-6 text-muted">Room count</dt><dd class="col-sm-6 fw-semibold" id="billRoomCount">—</dd>
              </dl>
              <div class="row g-3 mb-3">
                <div class="col-sm-6">
                  <label for="billStayDateFrom" class="form-label">Date from</label>
                  <input id="billStayDateFrom" name="stay_date_from" type="date" class="form-control">
                  <div class="invalid-feedback" data-bill-error-for="stay_date_from"></div>
                </div>
                <div class="col-sm-6">
                  <label for="billStayDateTo" class="form-label">Date to</label>
                  <input id="billStayDateTo" name="stay_date_to" type="date" class="form-control">
                  <div class="invalid-feedback" data-bill-error-for="stay_date_to"></div>
                </div>
              </div>
              <div class="mb-3">
                <label for="billRatePerDay" class="form-label">Daily booking price for all rooms (₹)</label>
                <input id="billRatePerDay" name="rate_per_day" type="number" min="0.01" step="0.01" class="form-control">
                <div class="invalid-feedback" data-bill-error-for="rate_per_day"></div>
              </div>
            @else
              <dl class="row mb-3">
                <dt class="col-sm-6 text-muted">Main guest</dt><dd class="col-sm-6 fw-semibold" id="billMainGuestNameDetail">—</dd>
                <dt class="col-sm-6 text-muted">Guest mobile</dt><dd class="col-sm-6 fw-semibold" id="billMainGuestMobileDetail">—</dd>
                <dt class="col-sm-6 text-muted">Guest house</dt><dd class="col-sm-6 fw-semibold" id="billGuestHouseNameDetail">—</dd>
                <dt class="col-sm-6 text-muted">Caretaker</dt><dd class="col-sm-6 fw-semibold" id="billCaretakerNameDetail">—</dd>
                <dt class="col-sm-6 text-muted">Caretaker mobile</dt><dd class="col-sm-6 fw-semibold" id="billCaretakerMobileDetail">—</dd>
                <dt class="col-sm-6 text-muted">Assigned rooms</dt><dd class="col-sm-6 fw-semibold" id="billAssignedRoomNumbersDetail">—</dd>
                <dt class="col-sm-6 text-muted">Date from</dt><dd class="col-sm-6 fw-semibold" id="billStayDateFromDetail">—</dd>
                <dt class="col-sm-6 text-muted">Date to</dt><dd class="col-sm-6 fw-semibold" id="billStayDateToDetail">—</dd>
                <dt class="col-sm-6 text-muted">Room count</dt><dd class="col-sm-6 fw-semibold" id="billRoomCountDetail">—</dd>
                <dt class="col-sm-6 text-muted">Daily booking price</dt><dd class="col-sm-6 fw-semibold" id="billRatePerDayDetail">—</dd>
              </dl>
            @endif
            <div class="d-flex justify-content-between border-top pt-3">
              <span>Billable days</span><strong id="billTotalDays">—</strong>
            </div>
          </div>

          <div class="d-flex justify-content-between border-top pt-3 mt-3">
            <span>Total bill</span><strong id="protocolBillTotal">—</strong>
          </div>
        </div>
        <div class="modal-footer">
          <a href="#" class="btn btn-outline-primary d-none" id="protocolBillDownloadButton" aria-busy="false">
            <span class="bill-download-idle"><i class="bi bi-download me-1" aria-hidden="true"></i>Download Bill PDF</span>
            <span class="bill-download-processing d-none"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Processing...</span>
          </a>
          <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Close</button>
          @if ($editable)
            <button type="submit" class="btn btn-primary" id="protocolBillSaveButton">Save Bill</button>
          @endif
        </div>
      @if ($editable)
        </form>
      @endif
    </div>
  </div>
</div>

@push('scripts')
  <script>
    $(function () {
      var isEditable = @json($editable);
      var modalElement = document.getElementById('protocolBillModal');
      var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
      var form = document.getElementById('protocolBillForm');
      var title = document.getElementById('protocolBillModalTitle');
      var loading = document.getElementById('protocolBillLoading');
      var errorBox = document.getElementById('protocolBillError');
      var saveButton = document.getElementById('protocolBillSaveButton');
      var downloadButton = document.getElementById('protocolBillDownloadButton');
      var vehicleFields = document.getElementById('protocolVehicleBillFields');
      var guestHouseFields = document.getElementById('protocolGuestHouseBillFields');
      var vehicleTotalKmInput = document.getElementById('billVehicleTotalKmInput');
      var ratePerKm = document.getElementById('billRatePerKm');
      var dailyAmount = document.getElementById('billDailyAmount');
      var dailyRateField = document.getElementById('billVehicleDailyAmountField');
      var ratePerKmField = document.getElementById('billVehicleRatePerKmField');
      var ratePerDay = document.getElementById('billRatePerDay');
      var stayDateFrom = document.getElementById('billStayDateFrom');
      var stayDateTo = document.getElementById('billStayDateTo');

      function money(amount) {
        return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(amount);
      }

      function numberValue(input) {
        var value = parseFloat(input.value);
        return Number.isFinite(value) ? value : null;
      }

      function dateCount() {
        var from = stayDateFrom.value;
        var to = stayDateTo.value;
        if (!from || !to) return null;
        var fromDate = new Date(from + 'T00:00:00Z');
        var toDate = new Date(to + 'T00:00:00Z');
        return Math.floor((toDate - fromDate) / 86400000) + 1;
      }

      function updatePreview() {
        if (!isEditable) return;

        var distance = null;
        var total = null;
        if (!vehicleFields.classList.contains('d-none')) {
          distance = numberValue(vehicleTotalKmInput);
          if (distance !== null && distance >= 0) {
            document.getElementById('billTotalKm').textContent = distance.toFixed(2) + ' km';
            if (dailyRateField.classList.contains('d-none')) {
              var rate = numberValue(ratePerKm);
              if (rate !== null) {
                var distanceCents = Math.round(distance * 100);
                var rateCents = Math.round(rate * 100);
                total = Math.round(distanceCents * rateCents / 100) / 100;
              }
            } else {
              total = numberValue(dailyAmount);
            }
          } else {
            document.getElementById('billTotalKm').textContent = '—';
          }
        } else if (!guestHouseFields.classList.contains('d-none')) {
          var days = dateCount();
          var dayRate = numberValue(ratePerDay);
          document.getElementById('billTotalDays').textContent = days && days > 0 ? days : '—';
          if (days && days > 0 && dayRate !== null) {
            total = Math.round(days * Math.round(dayRate * 100)) / 100;
          }
        }
        document.getElementById('protocolBillTotal').textContent = total === null ? '—' : money(total);
      }

      function setInputValue(id, value) {
        document.getElementById(id).value = value === null || value === undefined ? '' : value;
      }

      function setDetailValue(id, value) {
        document.getElementById(id).textContent = value === null || value === undefined || value === ''
          ? '—'
          : value;
      }

      function dateLabel(value) {
        if (!value) return '—';
        var date = new Date(value + 'T00:00:00Z');
        return Number.isNaN(date.getTime())
          ? value
          : new Intl.DateTimeFormat('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              timeZone: 'UTC'
            }).format(date);
      }

      function moneyOrDash(value) {
        var amount = parseFloat(value);
        return Number.isFinite(amount) ? money(amount) : '—';
      }

      function clearErrors() {
        errorBox.textContent = '';
        errorBox.classList.add('d-none');
        if (form) {
          Array.prototype.forEach.call(form.querySelectorAll('.is-invalid'), function (input) {
            input.classList.remove('is-invalid');
          });
          Array.prototype.forEach.call(form.querySelectorAll('[data-bill-error-for]'), function (message) {
            message.textContent = '';
          });
        }
      }

      function showErrors(errors) {
        var messages = [];
        Object.keys(errors || {}).forEach(function (key) {
          var input = form.querySelector('[name="' + key + '"]');
          var message = form.querySelector('[data-bill-error-for="' + key + '"]');
          var firstError = Array.isArray(errors[key]) ? errors[key][0] : errors[key];
          if (input) input.classList.add('is-invalid');
          if (message) message.textContent = firstError;
          messages.push(firstError);
        });
        errorBox.textContent = messages.join(' ');
        errorBox.classList.remove('d-none');
      }

      $(document).on('click', '.js-generate-protocol-bill, .js-view-protocol-bill', function () {
        var button = this;
        var requestNumber = button.getAttribute('data-request-number') || '';
        var editable = isEditable && button.classList.contains('js-generate-protocol-bill');
        clearErrors();
        if (form) form.action = editable ? button.getAttribute('data-bill-save-url') : '';
        if (saveButton) saveButton.classList.toggle('d-none', !editable);
        if (downloadButton) {
          downloadButton.href = button.getAttribute('data-bill-pdf-url') || '#';
          downloadButton.classList.add('d-none');
        }
        title.textContent = 'Bill for ' + requestNumber;
        loading.classList.remove('d-none');
        vehicleFields.classList.add('d-none');
        guestHouseFields.classList.add('d-none');
        modal.show();

        fetch(button.getAttribute('data-bill-url'), { headers: { 'Accept': 'application/json' } })
          .then(function (response) {
            if (!response.ok) throw new Error('Unable to load bill details.');
            return response.json();
          })
          .then(function (data) {
            var hasSavedBill = Boolean(data.bill);
            var bill = data.bill;
            if (!editable && !bill) throw new Error('This bill is no longer available.');
            bill = bill || {};
            if (data.request.type === 'vehicle') {
              vehicleFields.classList.remove('d-none');
              var isDailyBooking = Boolean(data.request.is_daily_booking);
              if (editable) {
                dailyRateField.classList.toggle('d-none', !isDailyBooking);
                ratePerKmField.classList.toggle('d-none', isDailyBooking);
                setInputValue('billVehicleTotalKmInput', bill.total_km || data.request.fare_distance);
                setInputValue('billRatePerKm', bill.rate_per_km);
                setInputValue('billDailyAmount', bill.total_amount !== null && bill.total_amount !== undefined ? bill.total_amount : data.request.fare_amount);
              } else {
                document.getElementById('billRatePerKmLabel').textContent = isDailyBooking ? 'Total price' : 'Price per km';
                setDetailValue('billRatePerKmDetail', moneyOrDash(isDailyBooking ? bill.total_amount : bill.rate_per_km));
                setDetailValue('billTotalKm', bill.total_km === null ? null : bill.total_km + ' km');
                setDetailValue('protocolBillTotal', moneyOrDash(bill.total_amount));
              }
            } else if (data.request.type === 'guesthouse') {
              guestHouseFields.classList.remove('d-none');
              var assignedRooms = Array.isArray(data.request.assigned_room_numbers)
                ? data.request.assigned_room_numbers.join(', ')
                : '';
              if (editable) {
                setDetailValue('billMainGuestName', data.request.main_guest_name);
                setDetailValue('billMainGuestMobile', data.request.main_guest_mobile);
                setDetailValue('billGuestHouseName', data.request.guest_house_name);
                setDetailValue('billCaretakerName', data.request.caretaker_name);
                setDetailValue('billCaretakerMobile', data.request.caretaker_mobile);
                setDetailValue('billAssignedRoomNumbers', assignedRooms);
                setInputValue('billStayDateFrom', data.request.date_from);
                setInputValue('billStayDateTo', data.request.date_to);
                setDetailValue('billRoomCount', data.request.room_count || '—');
                setInputValue('billRatePerDay', bill.rate_per_day);
              } else {
                setDetailValue('billMainGuestNameDetail', data.request.main_guest_name);
                setDetailValue('billMainGuestMobileDetail', data.request.main_guest_mobile);
                setDetailValue('billGuestHouseNameDetail', data.request.guest_house_name);
                setDetailValue('billCaretakerNameDetail', data.request.caretaker_name);
                setDetailValue('billCaretakerMobileDetail', data.request.caretaker_mobile);
                setDetailValue('billAssignedRoomNumbersDetail', assignedRooms);
                setDetailValue('billStayDateFromDetail', dateLabel(data.request.date_from));
                setDetailValue('billStayDateToDetail', dateLabel(data.request.date_to));
                setDetailValue('billRoomCountDetail', data.request.room_count || '—');
                setDetailValue('billRatePerDayDetail', moneyOrDash(bill.rate_per_day));
                setDetailValue('billTotalDays', bill.billable_days);
                setDetailValue('protocolBillTotal', moneyOrDash(bill.total_amount));
              }
            } else {
              throw new Error('Unsupported request type for billing.');
            }
            loading.classList.add('d-none');
            if (downloadButton) downloadButton.classList.toggle('d-none', !hasSavedBill);
            if (editable) updatePreview();
          })
          .catch(function () {
            loading.classList.add('d-none');
            errorBox.textContent = 'Unable to load bill details. Please try again.';
            errorBox.classList.remove('d-none');
          });
      });

      if (isEditable) {
        [vehicleTotalKmInput, ratePerKm, dailyAmount, ratePerDay].forEach(function (input) {
          input.addEventListener('input', updatePreview);
        });
        [stayDateFrom, stayDateTo].forEach(function (input) {
          input.addEventListener('input', updatePreview);
          input.addEventListener('change', updatePreview);
        });
      }

      if (downloadButton) {
        downloadButton.addEventListener('click', function (event) {
          event.preventDefault();
          if (downloadButton.getAttribute('aria-busy') === 'true') return;

          var idleLabel = downloadButton.querySelector('.bill-download-idle');
          var processingLabel = downloadButton.querySelector('.bill-download-processing');
          downloadButton.setAttribute('aria-busy', 'true');
          downloadButton.classList.add('disabled');
          idleLabel.classList.add('d-none');
          processingLabel.classList.remove('d-none');

          fetch(downloadButton.href, { headers: { 'Accept': 'application/pdf' }, credentials: 'same-origin' })
            .then(function (response) {
              if (!response.ok) throw new Error('Unable to download the bill PDF.');
              var disposition = response.headers.get('Content-Disposition') || '';
              var match = disposition.match(/filename="?([^";]+)"?/i);
              return response.blob().then(function (blob) {
                return { blob: blob, filename: match ? match[1] : 'bill.pdf' };
              });
            })
            .then(function (result) {
              var url = URL.createObjectURL(result.blob);
              var link = document.createElement('a');
              link.href = url;
              link.download = result.filename;
              document.body.appendChild(link);
              link.click();
              link.remove();
              window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
            })
            .catch(function (error) {
              errorBox.textContent = error.message || 'Unable to download the bill PDF. Please try again.';
              errorBox.classList.remove('d-none');
            })
            .finally(function () {
              downloadButton.setAttribute('aria-busy', 'false');
              downloadButton.classList.remove('disabled');
              idleLabel.classList.remove('d-none');
              processingLabel.classList.add('d-none');
            });
        });
      }
      if (form) {
        form.addEventListener('submit', function (event) {
          event.preventDefault();
          clearErrors();
          saveButton.disabled = true;
          fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
          })
            .then(function (response) {
              return response.json().then(function (data) {
                if (!response.ok) {
                  var error = new Error(data.message || 'Unable to save the bill.');
                  error.validationErrors = data.errors;
                  throw error;
                }
                return data;
              });
            })
            .then(function () {
              window.location.reload();
            })
            .catch(function (error) {
              if (error.validationErrors) {
                showErrors(error.validationErrors);
              } else {
                errorBox.textContent = error.message || 'Unable to save the bill. Please try again.';
                errorBox.classList.remove('d-none');
              }
            })
            .finally(function () {
              saveButton.disabled = false;
            });
        });
      }
    });
  </script>
@endpush
