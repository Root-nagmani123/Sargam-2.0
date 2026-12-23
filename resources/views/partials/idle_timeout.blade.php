{{--
    Screen inactivity time. Inside a screen's @push('scripts'):
        @include('partials.idle_timeout', ['screen' => 'student_medical_exemption'])
    Minutes per screen: config/idle_timeout.php → screens (0 / missing = off).
--}}
@php($idleOptions = \App\Support\IdleTimeout::options($screen))
@if ($idleOptions)
    <script src="{{ asset('js/idle-timeout.js') }}?v={{ @filemtime(public_path('js/idle-timeout.js')) ?: time() }}"></script>
    <script>
        window.IdleTimeout && window.IdleTimeout.start(@json($idleOptions));
    </script>
@endif
