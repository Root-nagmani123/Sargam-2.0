{{--
    Inactivity screen-out. Inside a screen's @push('scripts'):
        @include('admin.coe.partials.idle_timeout', ['screen' => 'faculty_question_paper'])
    Minutes per screen: config/coe.php → idle_timeout.screens (0 / missing = off).
--}}
@php($idleOptions = \App\Support\COE\IdleTimeout::options($screen))
@if ($idleOptions)
    <script src="{{ asset('js/coe-idle-timeout.js') }}?v={{ @filemtime(public_path('js/coe-idle-timeout.js')) ?: time() }}"></script>
    <script>
        window.CoeIdleTimeout && window.CoeIdleTimeout.start(@json($idleOptions));
    </script>
@endif
