@extends('admin.layouts.master')

@section('title', 'Today’s Mess Menus – All Courses')
@push('styles')
<style>
    .today-menu-shell { max-width: 1120px; }
    .meal-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; height: 100%; }
    .meal-card-title { color: var(--bs-secondary-color); font-size: .78rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
    .today-menu-heading { border-bottom: 1px solid var(--bs-border-color); padding-bottom: 1.25rem; }
</style>
@endpush
@section('content')
<div class="container-fluid today-menu-shell py-3">
    <header class="today-menu-heading d-flex flex-wrap align-items-center gap-3 mb-4">
        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-success-subtle text-success" style="width:52px;height:52px"><i class="bi bi-egg-fried fs-3"></i></span>
        <div class="me-auto"><h1 class="h3 fw-bold mb-1">Today’s Mess Menus</h1><p class="text-secondary mb-0">Menus for all courses</p></div>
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
                        <div class="col-md-6 col-xl-4">
                            <div class="meal-card p-3">
                                <div class="meal-card-title mb-2"><i class="bi bi-clock me-1"></i>{{ $meal }}</div>
                                @forelse($recipes as $recipe)
                                    <span class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2 me-1 mb-1">{{ $recipe }}</span>
                                @empty
                                    <span class="text-secondary small">No recipes listed</span>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @empty
        <div class="card border-0 shadow-sm rounded-3 text-center py-5">
            <div class="card-body"><span class="d-inline-flex rounded-circle bg-light text-secondary p-3 mb-3"><i class="bi bi-calendar2-x fs-3"></i></span><h2 class="h5 fw-bold">No menus posted for today</h2><p class="text-secondary mb-0">No course has a menu for today.</p></div>
        </div>
    @endforelse
</div>
@endsection
