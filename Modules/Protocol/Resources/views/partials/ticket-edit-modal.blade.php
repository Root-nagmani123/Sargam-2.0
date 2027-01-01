<button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#ticketEditModal">
  <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit Ticket Details
</button>

<div class="modal fade" id="ticketEditModal" tabindex="-1" aria-labelledby="ticketEditModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content protocol-modal" style="overflow: auto;">
      <form method="POST" action="{{ route('protocol.approval.ticket-details.update', $protocolRequest) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="_ticket_edit" value="1">

        <div class="modal-header">
          <h5 class="modal-title" id="ticketEditModalLabel">Edit Ticket Details</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          @error('journeys')
            <div class="alert alert-danger" role="alert">{{ $message }}</div>
          @enderror
          @foreach ($protocolRequest->requestable->journeys as $index => $journey)
            <div class="border rounded p-3 mb-3" data-ticket-journey-row>
              <input type="hidden" name="journeys[{{ $index }}][id]" value="{{ $journey->id }}">
              <h6 class="mb-3">Journey {{ $index + 1 }}</h6>
              @php
                $paymentOptions = ['Myself', 'Academy', 'Guest'];
                $ticketClass = old("journeys.$index.class", $journey->class);
                $savedPayment = $journey->payment_will_be_done_by;
                $isPrefixedOther = \Illuminate\Support\Str::startsWith((string) $savedPayment, 'Other: ');
                $savedPaymentIsOther = $savedPayment === 'Other' || $isPrefixedOther
                    || ($savedPayment !== null && ! in_array($savedPayment, $paymentOptions, true));
                $paymentSelection = old("journeys.$index.payment_will_be_done_by", $savedPaymentIsOther ? 'Other' : ($savedPayment ?? 'Myself'));
                $paymentOther = $savedPayment === 'Other' ? ''
                    : ($isPrefixedOther ? substr($savedPayment, 7)
                        : ($savedPaymentIsOther ? $savedPayment : ''));
                $paymentOther = old("journeys.$index.payment_will_be_done_by_other", $paymentOther);
              @endphp
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label" for="journeyOrigin{{ $index }}">Origin <span class="required-star">*</span></label>
                  <input id="journeyOrigin{{ $index }}" name="journeys[{{ $index }}][origin]" value="{{ old("journeys.$index.origin", $journey->origin) }}" class="form-control @error("journeys.$index.origin") is-invalid @enderror" required maxlength="150">
                  @error("journeys.$index.origin")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="journeyDestination{{ $index }}">Destination <span class="required-star">*</span></label>
                  <input id="journeyDestination{{ $index }}" name="journeys[{{ $index }}][destination]" value="{{ old("journeys.$index.destination", $journey->destination) }}" class="form-control @error("journeys.$index.destination") is-invalid @enderror" required maxlength="150">
                  @error("journeys.$index.destination")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyType{{ $index }}">Ticket Type <span class="required-star">*</span></label>
                  <select id="journeyType{{ $index }}" name="journeys[{{ $index }}][ticket_type]" class="form-select @error("journeys.$index.ticket_type") is-invalid @enderror" data-ticket-class-type-select required>
                    @foreach (['Air', 'Rail', 'Bus'] as $typeOption)
                      <option value="{{ $typeOption }}" @selected($typeOption === old("journeys.$index.ticket_type", $journey->ticket_type))>{{ $typeOption }}</option>
                    @endforeach
                  </select>
                  @error("journeys.$index.ticket_type")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyClass{{ $index }}">Class</label>
                  <select id="journeyClass{{ $index }}" name="journeys[{{ $index }}][class]" class="form-select @error("journeys.$index.class") is-invalid @enderror" data-ticket-class-select data-field-name="journeys[{{ $index }}][class]" data-selected-class="{{ $ticketClass }}"></select>
                  <input type="text" id="journeyClassOther{{ $index }}" class="form-control d-none mt-2 @error("journeys.$index.class") is-invalid @enderror" data-ticket-class-other maxlength="100" placeholder="Enter class" disabled>
                  @error("journeys.$index.class")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyDate{{ $index }}">Date of Journey <span class="required-star">*</span></label>
                  <input type="date" id="journeyDate{{ $index }}" name="journeys[{{ $index }}][date_of_journey]" value="{{ old("journeys.$index.date_of_journey", $journey->date_of_journey?->format('Y-m-d')) }}" class="form-control @error("journeys.$index.date_of_journey") is-invalid @enderror" required>
                  @error("journeys.$index.date_of_journey")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="journeyServiceName{{ $index }}">Train/Flight/Bus Name <span class="required-star">*</span></label>
                  <input id="journeyServiceName{{ $index }}" name="journeys[{{ $index }}][train_flight_bus_name]" value="{{ old("journeys.$index.train_flight_bus_name", $journey->train_flight_bus_name) }}" class="form-control @error("journeys.$index.train_flight_bus_name") is-invalid @enderror" required maxlength="150">
                  @error("journeys.$index.train_flight_bus_name")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="journeyServiceNo{{ $index }}">Train/Flight/Bus Number <span class="required-star">*</span></label>
                  <input id="journeyServiceNo{{ $index }}" name="journeys[{{ $index }}][train_flight_bus_no]" value="{{ old("journeys.$index.train_flight_bus_no", $journey->train_flight_bus_no) }}" class="form-control @error("journeys.$index.train_flight_bus_no") is-invalid @enderror" required maxlength="100">
                  @error("journeys.$index.train_flight_bus_no")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyQuota{{ $index }}">Quota</label>
                  <select id="journeyQuota{{ $index }}" name="journeys[{{ $index }}][quota]" class="form-select @error("journeys.$index.quota") is-invalid @enderror">
                    @foreach (['General', 'Tatkal'] as $quota)
                      <option value="{{ $quota }}" @selected(old("journeys.$index.quota", $journey->quota) === $quota)>{{ $quota }}</option>
                    @endforeach
                  </select>
                  @error("journeys.$index.quota")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyMeal{{ $index }}">Meal</label>
                  <select id="journeyMeal{{ $index }}" name="journeys[{{ $index }}][meal_type]" class="form-select @error("journeys.$index.meal_type") is-invalid @enderror">
                    <option value="">Select</option>
                    @foreach (\Modules\Protocol\Entities\TicketRequest::mealTypes() as $mealKey => $mealLabel)
                      <option value="{{ $mealKey }}" @selected(old("journeys.$index.meal_type", $journey->meal_type) === $mealKey)>{{ $mealLabel }}</option>
                    @endforeach
                  </select>
                  @error("journeys.$index.meal_type")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="journeyPayment{{ $index }}">Payment Will Be Done By</label>
                  <select id="journeyPayment{{ $index }}" name="journeys[{{ $index }}][payment_will_be_done_by]" class="form-select @error("journeys.$index.payment_will_be_done_by") is-invalid @enderror" data-payment-other-select data-other-payment-input="ticketPaymentOther{{ $index }}">
                    @foreach (array_merge($paymentOptions, ['Other']) as $paymentOption)
                      <option value="{{ $paymentOption }}" @selected($paymentSelection === $paymentOption)>{{ $paymentOption }}</option>
                    @endforeach
                  </select>
                  @error("journeys.$index.payment_will_be_done_by")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4" data-other-payment-container style="{{ $paymentSelection === 'Other' ? '' : 'display:none;' }}">
                  <label class="form-label" for="ticketPaymentOther{{ $index }}">Specify Other <span class="required-star">*</span></label>
                  <input type="text" id="ticketPaymentOther{{ $index }}" name="journeys[{{ $index }}][payment_will_be_done_by_other]" value="{{ $paymentOther }}" class="form-control @error("journeys.$index.payment_will_be_done_by_other") is-invalid @enderror" maxlength="93" placeholder="Enter payer" @required($paymentSelection === 'Other')>
                  @error("journeys.$index.payment_will_be_done_by_other")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-8">
                  <label class="form-label" for="journeyRemarks{{ $index }}">Remarks</label>
                  <textarea id="journeyRemarks{{ $index }}" name="journeys[{{ $index }}][remarks]" class="form-control @error("journeys.$index.remarks") is-invalid @enderror" rows="2" maxlength="1000">{{ old("journeys.$index.remarks", $journey->remarks) }}</textarea>
                  @error("journeys.$index.remarks")<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 d-flex align-items-center">
                  <input type="hidden" name="journeys[{{ $index }}][book_if_waiting]" value="0">
                  <div class="form-check">
                    <input type="checkbox" id="journeyWaiting{{ $index }}" name="journeys[{{ $index }}][book_if_waiting]" value="1" class="form-check-input" @checked(old("journeys.$index.book_if_waiting", $journey->book_if_waiting))>
                    <label class="form-check-label" for="journeyWaiting{{ $index }}">Book if waiting</label>
                  </div>
                </div>
              </div>
            </div>
          @endforeach
        </div>

        <div class="modal-footer">
          <button type="button" class="btn pr-btn-cancel" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Ticket Details</button>
        </div>
      </form>
    </div>
  </div>
</div>

@include('protocol::partials.ticket-class-picker-script')

<script>
  (function () {
    var modal = document.getElementById('ticketEditModal');
    modal.querySelectorAll('[data-payment-other-select]').forEach(function (select) {
      var input = document.getElementById(select.getAttribute('data-other-payment-input'));
      var container = input.closest('[data-other-payment-container]');
      var updateOtherPayer = function () {
        var visible = select.value === 'Other';
        container.style.display = visible ? '' : 'none';
        input.required = visible;
      };

      select.addEventListener('change', updateOtherPayer);
      updateOtherPayer();
    });
  })();
</script>

@if ($errors->any() && old('_ticket_edit'))
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      bootstrap.Modal.getOrCreateInstance(document.getElementById('ticketEditModal')).show();
    });
  </script>
@endif
