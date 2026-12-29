<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Mess menu - {{ $courseName }}</title>
    <style>
        @page { margin: 16mm; }
        /* No margin on html/body: in DomPDF it would cancel the @page margin */
        html, body { padding: 0; background: #ffffff; color: #232a35; font-family: DejaVu Sans, sans-serif; }
        body { font-size: 10px; }
        table { border-collapse: collapse; }

        /* Certificate-style double frame and footer, repeated on every page */
        .frame-outer { position: fixed; top: -8mm; left: -8mm; width: 194mm; height: 281mm; border: 2px solid #14263f; }
        .frame-inner { position: fixed; top: -6.5mm; left: -6.5mm; width: 191mm; height: 278mm; border: 1px solid #b08d4a; }
        .foot { position: fixed; bottom: -3mm; left: 0; width: 100%; text-align: center; color: #7a7f88; font-size: 7.5px; }

        .menu-page { page-break-after: always; }
        .menu-page.last { page-break-after: auto; }

        .brand { width: 100%; text-align: center; padding-bottom: 10px; }
        .brand-logo img { max-width: 70px; max-height: 58px; margin-bottom: 7px; }
        .academy { font-family: DejaVu Serif, serif; color: #14263f; font-size: 13px; font-weight: bold; }
        .academy-sub { color: #6c727c; font-size: 8.5px; margin-top: 3px; }

        .title { text-align: center; font-family: DejaVu Serif, serif; color: #6e1f2c; font-size: 25px; padding: 5px 0 9px; }
        .title-rule { width: 46mm; margin: 0 auto 14px; border-top: 2px solid #b08d4a; border-bottom: 1px solid #b08d4a; height: 2px; }

        .plaque { width: 100%; background: #14263f; color: #ffffff; margin-bottom: 8px; }
        .plaque td { vertical-align: middle; padding: 11px 14px; }
        .plaque .day { width: 20mm; text-align: center; font-family: DejaVu Serif, serif; font-size: 30px; line-height: 1; color: #e2c68c; border-right: 1px solid #52617a; }
        .plaque .weekday { font-family: DejaVu Serif, serif; font-size: 14px; font-weight: bold; }
        .plaque .month { font-size: 9px; color: #c4cbd8; margin-top: 2px; }
        .plaque .course { width: 82mm; text-align: right; font-size: 11px; font-weight: bold; }

        .meal-section { page-break-inside: avoid; border-bottom: 1px solid #d5cfc1; }
        .meal-table { width: 100%; }
        .meal-table > tbody > tr > td, .meal-table > tr > td { vertical-align: top; }
        .meal-label { width: 38mm; padding: 14px 8px 12px 2px; }
        .meal-head { margin: 0; font-family: DejaVu Serif, serif; color: #6e1f2c; font-size: 13px; font-weight: bold; text-transform: capitalize; }
        .meal-accent { width: 22px; border-top: 3px solid #b08d4a; margin-top: 6px; }
        .meal-dishes { padding: 8px 0 8px 12px; border-left: 1px solid #d5cfc1; }

        .recipe-list { width: 100%; table-layout: fixed; }
        .recipe-list td { vertical-align: middle; padding: 4px 0; }
        .recipe-list td.recipe-photo { width: 9mm; }
        .recipe-photo img { width: 32px; height: 32px; border: 1px solid #b08d4a; border-radius: 17px; }
        .recipe-mark { display: block; width: 32px; height: 32px; border: 1px solid #d5cfc1; border-radius: 17px; color: #b08d4a; font-size: 13px; line-height: 30px; text-align: center; }
        .recipe-list td.recipe-name { width: 57mm; padding-left: 6px; font-size: 10.5px; }

        .empty { color: #8a8f97; font-size: 9px; font-style: italic; padding: 8px 0; }
        .no-menu { color: #5f6570; font-size: 11px; text-align: center; margin-top: 30px; padding: 40px 20px; border: 1px dashed #b08d4a; }
    </style>
</head>
<body>
<div class="frame-outer"></div>
<div class="frame-inner"></div>
<div class="foot">Lal Bahadur Shastri National Academy of Administration &middot; Mess Menu</div>

@forelse($menus as $menu)
    @php($menuDay = \Illuminate\Support\Carbon::parse($menu->menu_date))
    <section class="menu-page {{ $loop->last ? 'last' : '' }}">
        <div class="brand">
            <div class="brand-logo">@if($logo)<img src="{{ $logo }}" alt="LBSNAA">@endif</div>
            <div class="academy">Lal Bahadur Shastri National Academy of Administration</div>
            <div class="academy-sub">Mussoorie &middot; Mess Dining</div>
        </div>

        <div class="title">Daily Menu</div>
        <div class="title-rule"></div>

        <table class="plaque"><tr>
            <td class="day">{{ $menuDay->format('d') }}</td>
            <td>
                <div class="weekday">{{ $menuDay->format('l') }}</div>
                <div class="month">{{ $menuDay->format('F Y') }}</div>
            </td>
            <td class="course">{{ $courseName }}</td>
        </tr></table>

        @foreach($menu->meals as $meal => $recipes)
            <div class="meal-section">
                <table class="meal-table"><tr>
                    <td class="meal-label">
                        <h2 class="meal-head">{{ $meal }}</h2>
                        <div class="meal-accent"></div>
                    </td>
                    <td class="meal-dishes">
                        @forelse(collect($recipes)->chunk(2) as $row)
                            <table class="recipe-list"><tr>
                                @foreach($row as $recipe)
                                    <td class="recipe-photo">
                                        @if($recipe['image'])<img src="{{ $recipe['image'] }}" alt="">@else<span class="recipe-mark">&bull;</span>@endif
                                    </td>
                                    <td class="recipe-name">{{ $recipe['name'] }}</td>
                                @endforeach
                                @if($row->count() === 1)
                                    <td class="recipe-photo"></td>
                                    <td class="recipe-name"></td>
                                @endif
                            </tr></table>
                        @empty
                            <div class="empty">No recipes listed</div>
                        @endforelse
                    </td>
                </tr></table>
            </div>
        @endforeach
    </section>
@empty
    <section class="menu-page last">
        <div class="brand">
            <div class="brand-logo">@if($logo)<img src="{{ $logo }}" alt="LBSNAA">@endif</div>
            <div class="academy">Lal Bahadur Shastri National Academy of Administration</div>
            <div class="academy-sub">Mussoorie &middot; Mess Dining</div>
        </div>

        <div class="title">Menu Schedule</div>
        <div class="title-rule"></div>

        <table class="plaque"><tr>
            <td>
                <div class="weekday">{{ \Illuminate\Support\Carbon::parse($dateFrom)->format('d M Y') }} &ndash; {{ \Illuminate\Support\Carbon::parse($dateTo)->format('d M Y') }}</div>
            </td>
            <td class="course">{{ $courseName }}</td>
        </tr></table>

        <div class="no-menu">No menus have been published for this course and date range.</div>
    </section>
@endforelse
</body>
</html>
