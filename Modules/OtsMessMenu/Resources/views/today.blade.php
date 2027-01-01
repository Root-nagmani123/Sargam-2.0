@extends('admin.layouts.master')

@section('title', 'Today’s Mess Menu')
@push('styles')
<style>
    .today-menu { max-width: 1120px; }
    .today-menu-date { color: var(--ds-ink-muted); font-weight: 500; }

    .today-menu .today-menu-course { color: var(--ds-primary); padding-left: var(--ds-space-4); padding-right: var(--ds-space-4); }
    .today-menu .today-menu-course h2 { color: inherit; }

    /* Each meal's label has its own soft colour */
    .meal-row--breakfast { --meal-color: #b45309; --meal-tint: #fff4dc; }
    .meal-row--morning { --meal-color: #0f766e; --meal-tint: #e0f7f3; }
    .meal-row--lunch { --meal-color: #15803d; --meal-tint: #e6f7e9; }
    .meal-row--evening { --meal-color: #be185d; --meal-tint: #fdebf3; }
    .meal-row--dinner { --meal-color: #4338ca; --meal-tint: #ebecfe; }

    /* One row per meal: name, dishes, feedback */
    .meal-row { display: grid; grid-template-columns: 9rem minmax(0, 1fr) 20rem; gap: var(--ds-space-4); padding: var(--ds-space-4); align-items: start; }
    .meal-row + .meal-row { border-top: 1px solid var(--ds-line); }
    .meal-name { justify-self: start; background: var(--meal-tint); border-radius: var(--ds-radius); color: var(--meal-color); font-size: .9375rem; font-weight: 600; margin: 0; padding: var(--ds-space-1) var(--ds-space-2); }
    .meal-dishes { columns: 2; column-gap: var(--ds-space-4); list-style: none; margin: 0; padding: 0; color: var(--ds-ink); }
    .meal-dishes li { break-inside: avoid; overflow-wrap: anywhere; padding-bottom: var(--ds-space-2); }
    .meal-note { color: var(--ds-ink-muted); font-size: .875rem; margin: 0; }
    .meal-feedback { background: var(--ds-surface-2); border-radius: var(--ds-radius-card); padding: var(--ds-space-3); }
    .meal-feedback-title { color: var(--ds-ink); font-size: .875rem; font-weight: 600; margin: 0 0 var(--ds-space-1); }
    .meal-comment { color: var(--ds-ink); font-size: .875rem; overflow-wrap: anywhere; white-space: pre-wrap; margin: 0 0 var(--ds-space-1); }

    .meal-stars { display: flex; margin-left: -.25rem; }
    .meal-stars button { background: transparent; border: 0; border-radius: var(--ds-radius); color: #c3cad5; font-size: 1.75rem; line-height: 1; padding: .125rem .25rem; }
    .meal-stars button.is-selected, .meal-stars-given { color: #d99a00; }
    .meal-stars button:focus-visible { box-shadow: var(--ds-focus-ring); outline: none; }
    .meal-stars-given { font-size: 1.25rem; letter-spacing: .125rem; line-height: 1.3; }

    @media (max-width: 991.98px) {
        .today-menu .today-menu-course { padding-left: var(--ds-space-3); padding-right: var(--ds-space-3); }
        .meal-row { grid-template-columns: minmax(0, 1fr); gap: var(--ds-space-3); padding: var(--ds-space-3); }
    }
</style>
@endpush
@section('content')
<div class="container-fluid today-menu">
    {{-- Also lists validation errors --}}
    <x-session_message />
    <header class="ds-page-header">
        <div>
            <h1 class="ds-page-title">Today’s Mess Menu</h1>
            <p class="ds-page-subtitle mb-0">You can rate each meal once it is over.</p>
        </div>
        <span class="today-menu-date">{{ \Illuminate\Support\Carbon::parse($today)->format('l, d F Y') }}</span>
    </header>

    @forelse($menus as $menu)
        <section class="ds-card ds-section" aria-labelledby="menu-{{ $menu->pk }}">
            <div class="ds-card-header today-menu-course"><h2 class="h6 fw-semibold mb-0" id="menu-{{ $menu->pk }}">{{ $menu->course_name }}</h2></div>
            @foreach($menu->meals as $meal => $recipes)
                @php($savedFeedback = $submittedFeedbacks->get($menu->pk . '|' . $meal))
                <div class="meal-row meal-row--{{ strtolower($meal) }}">
                    <h3 class="meal-name">{{ $meal }}</h3>

                    @if($recipes->isEmpty())
                        <p class="meal-note">No recipes listed</p>
                    @else
                        <ul class="meal-dishes">
                            @foreach($recipes as $recipe)<li>{{ $recipe }}</li>@endforeach
                        </ul>
                    @endif

                    <div class="meal-feedback">
                        @if($savedFeedback)
                            <p class="meal-feedback-title">Your rating</p>
                            <div class="meal-stars-given" role="img" aria-label="{{ (int) $savedFeedback->rating }} out of 5 stars">{{ str_repeat('★', (int) $savedFeedback->rating) }}{{ str_repeat('☆', 5 - (int) $savedFeedback->rating) }}</div>
                            @if(trim((string) $savedFeedback->feedback) !== '')
                                <p class="meal-comment">{{ $savedFeedback->feedback }}</p>
                            @endif
                            <p class="meal-note">Submitted at {{ \Illuminate\Support\Carbon::parse($savedFeedback->created_at)->format('h:i A') }}</p>
                        @elseif(! \Modules\OtsMessMenu\Support\MealSlots::feedbackIsOpen($meal))
                            <p class="meal-note">Feedback opens at {{ \Modules\OtsMessMenu\Support\MealSlots::feedbackOpensAt($meal)->format('h:i A') }}</p>
                        @else
                            <form method="POST" action="{{ route('mess-menu.feedback.store') }}" class="js-feedback-form" novalidate>
                                @csrf
                                <input type="hidden" name="menu_id" value="{{ $menu->pk }}">
                                <input type="hidden" name="meal_slot" value="{{ $meal }}">
                                <input type="hidden" name="rating" class="js-rating-value" required>
                                <p class="meal-feedback-title">Rate this meal</p>
                                <div class="meal-stars js-stars" role="radiogroup" aria-label="{{ $meal }} rating">
                                    @for($rating = 1; $rating <= 5; $rating++)
                                        <button type="button" class="js-rating-star" data-rating="{{ $rating }}" role="radio" aria-checked="false" aria-label="{{ $rating }} star{{ $rating === 1 ? '' : 's' }}">★</button>
                                    @endfor
                                </div>
                                {{-- Shown once a rating is chosen --}}
                                <div class="js-feedback-details mt-2" hidden>
                                    <label class="form-label small mb-1" for="feedback-{{ $menu->pk }}-{{ strtolower($meal) }}">Comment (optional)</label>
                                    <textarea class="form-control form-control-sm" id="feedback-{{ $menu->pk }}-{{ strtolower($meal) }}" name="feedback" rows="2" maxlength="500"></textarea>
                                    <div class="d-flex align-items-center justify-content-between gap-3 mt-2">
                                        <span class="meal-note">Final once sent.</span>
                                        <button class="btn btn-sm btn-primary flex-shrink-0" type="submit">Send feedback</button>
                                    </div>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>
    @empty
        <div class="ds-card">
            <div class="ds-empty-state">
                <h2 class="h6 fw-semibold mb-1">No menu posted for today</h2>
                <p class="mb-0">Your course’s menu will appear here once the mess adds it.</p>
            </div>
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
                form.querySelector('.js-feedback-details').hidden = false;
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
