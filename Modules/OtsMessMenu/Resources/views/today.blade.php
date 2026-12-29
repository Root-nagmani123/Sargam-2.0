@extends('admin.layouts.master')

@section('title', 'Today’s Mess Menu')
@push('styles')
<style>
    .today-menu-shell { max-width: 1120px; }
    .meal-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; height: 100%; }
    .meal-card-title { color: var(--bs-secondary-color); font-size: .78rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .today-menu-heading { border-bottom: 1px solid var(--bs-border-color); padding-bottom: 1.25rem; }
    .meal-feedback { border-top: 1px solid var(--bs-border-color); margin-top: 1rem; padding-top: 1rem; }
    .meal-stars { display: flex; gap: .2rem; }
    .meal-stars button { background: transparent; border: 0; color: #b8c0cc; font-size: 1.65rem; line-height: 1; padding: .05rem .15rem; }
    .meal-stars button.is-selected, .meal-stars button.is-active { color: #e5a400; }
    .meal-stars button:focus-visible { outline: 2px solid #198754; outline-offset: 2px; border-radius: .2rem; }
</style>
@endpush
@section('content')
<div class="container-fluid today-menu-shell py-3">
    <x-session_message />
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <header class="today-menu-heading d-flex flex-wrap align-items-center gap-3 mb-4">
        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-success-subtle text-success" style="width:52px;height:52px"><i class="bi bi-egg-fried fs-3"></i></span>
        <div class="me-auto"><h1 class="h3 fw-bold mb-1">Today’s Mess Menu</h1><p class="text-secondary mb-0">Menus for your registered course</p></div>
        <span class="badge rounded-pill bg-light text-dark border px-3 py-2 fs-6"><i class="bi bi-calendar3 text-success me-2"></i>{{ \Illuminate\Support\Carbon::parse($today)->format('l, d F Y') }}</span>
    </header>

    @forelse($menus as $menu)
        <section class="card border-0 shadow-sm rounded-3 mb-4 overflow-hidden">
            <div class="card-header bg-body p-3 p-md-4 d-flex flex-wrap align-items-center gap-2">
                <span class="rounded-2 bg-success-subtle text-success d-inline-flex align-items-center justify-content-center" style="width:42px;height:42px"><i class="bi bi-mortarboard fs-5"></i></span>
                <div><h2 class="h5 fw-bold mb-0">{{ $menu->course_name }}</h2><div class="small text-secondary">Daily menu</div></div>
                <span class="badge rounded-pill bg-success-subtle text-success-emphasis ms-auto px-3 py-2">Today</span>
            </div>
            <div class="card-body p-3 p-md-4">
                <div class="row g-3">
                    @foreach($menu->meals as $meal => $recipes)
                        @php($savedFeedback = $submittedFeedbacks->get($menu->pk . '|' . $meal))
                        <div class="col-md-6 col-xl-4">
                            <div class="meal-card p-3">
                                <div class="meal-card-title mb-2"><i class="bi bi-clock me-1"></i>{{ $meal }}</div>
                                <div class="mb-2">
                                    @forelse($recipes as $recipe)
                                        <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2 me-1 mb-1">{{ $recipe }}</span>
                                    @empty
                                        <span class="text-secondary small">No recipes listed</span>
                                    @endforelse
                                </div>

                                <div class="meal-feedback">
                                    @if($savedFeedback)
                                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                            <span class="small fw-semibold">Your rating</span>
                                            <span class="text-warning" aria-label="{{ (int) $savedFeedback->rating }} out of 5 stars">{{ str_repeat('★', (int) $savedFeedback->rating) }}{{ str_repeat('☆', 5 - (int) $savedFeedback->rating) }}</span>
                                        </div>
                                        @if(trim((string) $savedFeedback->feedback) !== '')
                                            <p class="small mb-2" style="white-space:pre-wrap">{{ $savedFeedback->feedback }}</p>
                                        @endif
                                        <div class="small text-secondary"><i class="bi bi-lock me-1"></i>Submitted {{ \Illuminate\Support\Carbon::parse($savedFeedback->created_at)->format('h:i A') }}. This feedback is final.</div>
                                    @else
                                        <form method="POST" action="{{ route('mess-menu.feedback.store') }}" class="js-feedback-form" novalidate>
                                            @csrf
                                            <input type="hidden" name="menu_id" value="{{ $menu->pk }}">
                                            <input type="hidden" name="meal_slot" value="{{ $meal }}">
                                            <label class="form-label small fw-semibold mb-2">Rate {{ strtolower($meal) }}</label>
                                            <input type="hidden" name="rating" class="js-rating-value" required>
                                            <div class="meal-stars js-stars mb-2" role="radiogroup" aria-label="{{ $meal }} rating">
                                                @for($rating = 1; $rating <= 5; $rating++)
                                                    <button type="button" class="js-rating-star" data-rating="{{ $rating }}" role="radio" aria-checked="false" aria-label="{{ $rating }} star{{ $rating === 1 ? '' : 's' }}">★</button>
                                                @endfor
                                            </div>
                                            <label class="form-label small fw-semibold" for="feedback-{{ $menu->pk }}-{{ strtolower($meal) }}">Comment <span class="text-secondary fw-normal">(optional)</span></label>
                                            <textarea class="form-control form-control-sm" id="feedback-{{ $menu->pk }}-{{ strtolower($meal) }}" name="feedback" rows="2" maxlength="500" placeholder="Share a comment (up to 500 characters)"></textarea>
                                            <div class="form-text mb-2">Up to 500 characters.</div>
                                            <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-send me-1"></i>Send feedback</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @empty
        <div class="card border-0 shadow-sm rounded-3 text-center py-5">
            <div class="card-body"><span class="d-inline-flex rounded-circle bg-light text-secondary p-3 mb-3"><i class="bi bi-calendar2-x fs-3"></i></span><h2 class="h5 fw-bold">No menus posted for today</h2><p class="text-secondary mb-0">There are no menus available for your registered course today.</p></div>
        </div>
    @endforelse
</div>
@endsection
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-feedback-form').forEach(function (form) {
        const ratingInput = form.querySelector('.js-rating-value');
        const stars = Array.from(form.querySelectorAll('.js-rating-star'));
        const paintStars = function (value) {
            stars.forEach(function (star) {
                const selected = Number(star.dataset.rating) <= value;
                star.classList.toggle('is-selected', selected);
                star.setAttribute('aria-checked', Number(star.dataset.rating) === value ? 'true' : 'false');
            });
        };
        stars.forEach(function (star) {
            star.addEventListener('click', function () {
                ratingInput.value = star.dataset.rating;
                paintStars(Number(ratingInput.value));
                $(ratingInput).valid();
            });
            star.addEventListener('mouseenter', function () { paintStars(Number(star.dataset.rating)); });
        });
        form.querySelector('.js-stars').addEventListener('mouseleave', function () { paintStars(Number(ratingInput.value || 0)); });
        $(form).validate({
            ignore: [],
            rules: { rating: { required: true, min: 1, max: 5 }, feedback: { maxlength: 500 } },
            messages: { rating: { required: 'Please choose a star rating.' }, feedback: { maxlength: 'Feedback must be 500 characters or fewer.' } },
            errorElement: 'div',
            errorClass: 'invalid-feedback d-block',
            errorPlacement: function (error, element) {
                if (element.hasClass('js-rating-value')) error.insertAfter(form.querySelector('.js-stars'));
                else error.insertAfter(element);
            },
            submitHandler: function (form) {
                const button = form.querySelector('button[type="submit"]');
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Sending…';
                form.submit();
            }
        });
    });
});
</script>
@endpush
