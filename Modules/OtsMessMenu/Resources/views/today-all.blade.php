@extends('admin.layouts.master')

@section('title', 'Today’s Mess Menus – All Courses')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
<div class="container-fluid today-menu">
    <header class="ds-page-header">
        <div>
            <h1 class="ds-page-title">Today’s Mess Menus</h1>
            <p class="ds-page-subtitle mb-0">Menus for all courses</p>
        </div>
        <span class="today-menu-date">{{ \Illuminate\Support\Carbon::parse($today)->format('l, d F Y') }}</span>
    </header>

    @forelse($menus as $menu)
        <section class="ds-card ds-section" aria-labelledby="menu-{{ $menu->pk }}">
            <div class="ds-card-header today-menu-course"><h2 class="h6 fw-semibold mb-0" id="menu-{{ $menu->pk }}">{{ $menu->course_name }}</h2></div>
            @foreach($menu->meals as $meal => $recipes)
                <div class="meal-row meal-row--readonly meal-row--{{ strtolower($meal) }}">
                    <h3 class="meal-name">{{ $meal }}</h3>
                    @if($recipes->isEmpty())
                        <p class="meal-note">No recipes listed</p>
                    @else
                        <ul class="meal-dishes">
                            @foreach($recipes as $recipe)<li>{{ $recipe }}</li>@endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </section>
    @empty
        <div class="ds-card">
            <div class="ds-empty-state">
                <h2 class="h6 fw-semibold mb-1">No menus posted for today</h2>
                <p class="mb-0">No course has a menu for today.</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
