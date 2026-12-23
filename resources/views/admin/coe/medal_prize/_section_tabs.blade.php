{{-- $section (ti | crs), $route: which section's page is shown. Stands in for Figma's "Switch profile"
     (prototype only); once wired, each user sees only the section assigned to them. --}}
<nav class="coe-tabs mb-3" aria-label="Section">
    @foreach (\App\Http\Controllers\Admin\COE\MedalPrizeController::SECTIONS as $key => [$name])
        <a href="{{ route($route, ['section' => $key]) }}" @class(['coe-tab', 'is-active' => $key === $section])
           @if ($key === $section) aria-current="page" @endif>{{ $name }}</a>
    @endforeach
</nav>
