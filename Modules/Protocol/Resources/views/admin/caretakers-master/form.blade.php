@include('protocol::partials.style')
<div class="container-fluid protocol-page py-3">
  <x-breadcrum
    :title="$heading"
    :items="[
      'Home',
      ['label' => 'Protocol', 'url' => route('protocol.dashboard')],
      ['label' => 'Caretaker Master', 'url' => route('protocol.caretaker-master.index')],
      $heading,
    ]"
    :showBack="true"
    :buttonUrl="route('protocol.caretaker-master.index')"
    buttonIcon="arrow_back"
  />
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h2 class="h5 mb-0">{{ $heading }}</h2>
      <a href="{{ route('protocol.caretaker-master.index') }}" class="btn btn-sm btn-outline-secondary">Back to Caretaker Master</a>
    </div>
    <div class="card-body">
      <form method="POST" action="{{ $action }}">
        @csrf
        @if ($method !== 'POST')
          @method($method)
        @endif
        <div class="row g-3">
          <div class="col-md-6">
            <label for="caretakerName" class="form-label">Name <span class="text-danger">*</span></label>
            <input id="caretakerName" name="name" type="text" maxlength="255" required
              value="{{ old('name', $caretaker->name) }}" class="form-control @error('name') is-invalid @enderror">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-6">
            <label for="caretakerMobile" class="form-label">Mobile <span class="text-danger">*</span></label>
            <input id="caretakerMobile" name="mobile" type="tel" maxlength="30" required
              value="{{ old('mobile', $caretaker->mobile) }}" class="form-control @error('mobile') is-invalid @enderror">
            @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-6">
            <label for="caretakerGuestHouse" class="form-label">Guest House <span class="text-muted">(optional)</span></label>
            <select id="caretakerGuestHouse" name="guest_house_id" class="form-select @error('guest_house_id') is-invalid @enderror">
              <option value="">Not linked to a guest house</option>
              @foreach ($guestHouses as $id => $name)
                <option value="{{ $id }}" @selected((string) old('guest_house_id', $caretaker->guest_house_id) === (string) $id)>{{ $name }}</option>
              @endforeach
            </select>
            @error('guest_house_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
        </div>
        <div class="d-flex gap-2 mt-4">
          <button type="submit" class="btn btn-primary">Save Caretaker</button>
          <a href="{{ route('protocol.caretaker-master.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>
</div>
