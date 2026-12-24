<?php

namespace App\Http\Controllers\Admin\Athletics;

use App\Models\Athletics\AthleticsDrive;
use App\Models\Athletics\AthleticsEvent;
use App\Models\Athletics\AthleticsHouse;
use App\Models\Athletics\AthleticsMedal;
use App\Models\CourseMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Athletics Meet reports. Every figure comes from athletics_results; medals are
 * counted by position (1st Gold, 2nd Silver, 3rd Bronze), as the result sheet
 * ranks them, so a medal picked against the wrong position cannot skew a count.
 * Result volumes are a few hundred lines a meet, so lines are aggregated in PHP.
 */
class ReportController extends AthleticsController
{
    private const MEDALS = [1 => 'gold', 2 => 'silver', 3 => 'bronze'];

    private const CATEGORY = ['male' => 'Men', 'female' => 'Women'];

    /* ------------------------------------------------------------------ Overall Champion */

    public function champion(Request $request)
    {
        $filters = $this->championFilters($request);

        return view('admin.athletics.reports.champion', [
            'rows' => $this->champions($filters),
            'filters' => $filters,
            'courses' => $this->courseOptions(),
        ]);
    }

    public function championExport(Request $request, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->champions($this->championFilters($request)), [
            'sno' => $this->snoColumn(),
            'year' => ['heading' => 'Year', 'width' => '7%', 'value' => fn ($r) => $r->year],
            'course' => ['heading' => 'Course', 'width' => '10%', 'value' => fn ($r) => $r->course],
            'champion' => ['heading' => 'Overall Champion', 'width' => '18%', 'value' => fn ($r) => $r->label],
            'house' => ['heading' => 'House', 'width' => '11%', 'value' => fn ($r) => $r->house],
            'category' => ['heading' => 'Category', 'width' => '9%', 'value' => fn ($r) => $r->category],
            'events' => ['heading' => 'Events Won', 'width' => '17%', 'value' => fn ($r) => $r->events_won],
            'medals' => ['heading' => 'Medals (G/S/B)', 'width' => '10%', 'align' => 'center', 'value' => fn ($r) => "{$r->gold} / {$r->silver} / {$r->bronze}"],
            'points' => ['heading' => 'Total Points', 'width' => '10%', 'align' => 'center', 'value' => fn ($r) => $r->points],
        ], 'Overall Champion', 'AthleticsOverallChampion', 'landscape');
    }

    /** One OT's results in a course, with the top three of each event they took part in. */
    public function championShow(int $course, int $student)
    {
        $courseRow = CourseMaster::findOrFail($course, ['pk', 'course_name', 'couse_short_name']);
        $mine = $this->results(['course' => $course])->where('student_master_pk', $student)->values();
        abort_if($mine->isEmpty(), 404);

        $first = $mine->first();
        $standings = $this->results(['course' => $course])
            ->whereIn('drive_id', $mine->pluck('drive_id')->unique())
            ->where('position', '<=', 3)
            ->sortBy('position')
            ->groupBy(fn ($r) => $r->drive_id.'-'.$r->event_id);

        return view('admin.athletics.reports.champion_show', [
            'course' => static::courseLabel($courseRow),
            'ot' => $first,
            'category' => self::CATEGORY[AthleticsDrive::normaliseGender($first->ot_gender)] ?? '—',
            'mine' => $mine->sortBy([['start_date', 'desc'], ['position', 'asc']])->values(),
            'standings' => $standings,
            'medals' => AthleticsMedal::active()->orderByDesc('marks')->get(['name', 'marks']),
        ]);
    }

    private function championFilters(Request $request): array
    {
        $tab = $request->query('tab') === 'archived' ? 'archived' : 'active';
        $years = (int) $request->query('years');
        $end = (int) $request->query('end_year');

        return [
            'tab' => $tab,
            'course' => (int) $request->query('course') ?: null,
            'years' => in_array($years, [1, 3, 5, 10], true) ? $years : 5,
            'end_year' => $end >= 2000 && $end <= 2100 ? $end : (int) now()->year,
        ];
    }

    /** The highest-scoring OT of each course and category (Men / Women) in the year window. */
    private function champions(array $f): Collection
    {
        $from = $f['end_year'] - $f['years'] + 1;
        $courses = $this->courseNames();

        return $this->results(['tab' => $f['tab'], 'course' => $f['course']])
            ->filter(fn ($r) => $r->student_master_pk && $r->year >= $from && $r->year <= $f['end_year'])
            ->groupBy(fn ($r) => $r->course_master_pk.'|'.(AthleticsDrive::normaliseGender($r->ot_gender) ?? '-'))
            ->map(function (Collection $lines) use ($courses) {
                $best = $lines->groupBy('student_master_pk')
                    ->map(fn (Collection $own) => $this->tally($own) + ['lines' => $own])
                    ->sort(fn ($a, $b) => [$b['points'], $b['gold'], $b['silver'], $b['bronze']] <=> [$a['points'], $a['gold'], $a['silver'], $a['bronze']])
                    ->first();
                $ot = $best['lines']->sortByDesc('start_date')->first();

                return (object) [
                    'year' => $lines->max('year'),
                    'course_pk' => (int) $ot->course_master_pk,
                    'course' => $courses->get($ot->course_master_pk, '—'),
                    'student_pk' => (int) $ot->student_master_pk,
                    'name' => $ot->display_name,
                    'ot_code' => $ot->generated_OT_code,
                    'label' => static::otLabel($ot),
                    'house' => $ot->house_name ?? '—',
                    'category' => self::CATEGORY[AthleticsDrive::normaliseGender($ot->ot_gender)] ?? '—',
                    'events_won' => $best['lines']->where('position', 1)->pluck('event_name')->unique()->implode(', ') ?: '—',
                    'gold' => $best['gold'], 'silver' => $best['silver'], 'bronze' => $best['bronze'],
                    'points' => $best['points'],
                ];
            })
            ->sortBy([['year', 'desc'], ['course', 'asc'], ['category', 'asc']])
            ->values();
    }

    /* ------------------------------------------------------- Nomination for Individual Event */

    public function nominations(Request $request)
    {
        $filters = $this->nominationFilters($request);

        return view('admin.athletics.reports.nominations', [
            'rows' => $this->nominationRows($filters),
            'filters' => $filters,
            'events' => AthleticsEvent::where('participation', 'individual')->orderBy('name')->get(['id', 'name']),
            'houses' => AthleticsHouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function nominationsExport(Request $request, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->nominationRows($this->nominationFilters($request)), [
            'sno' => $this->snoColumn(),
            'ot' => ['heading' => 'OT Participant', 'width' => '26%', 'value' => fn ($r) => static::otLabel($r)],
            'course' => ['heading' => 'Course', 'width' => '14%', 'value' => fn ($r) => $r->course],
            'house' => ['heading' => 'House', 'width' => '16%', 'value' => fn ($r) => $r->house_name ?? '—'],
            'event' => ['heading' => 'Event', 'width' => '22%', 'value' => fn ($r) => $r->event_name],
            'gender' => ['heading' => 'Gender', 'width' => '14%', 'value' => fn ($r) => AthleticsEvent::GENDERS[$r->event_gender] ?? $r->event_gender],
        ], 'Nomination for Individual Event', 'AthleticsIndividualNominations');
    }

    private function nominationFilters(Request $request): array
    {
        $gender = $request->query('gender');

        return [
            'tab' => $request->query('tab') === 'archived' ? 'archived' : 'active',
            'event' => (int) $request->query('event') ?: null,
            'gender' => is_string($gender) && isset(AthleticsEvent::GENDERS[$gender]) ? $gender : null,
            'house' => (int) $request->query('house') ?: null,
        ];
    }

    /** One row per OT per individual event they are nominated for (rejected nominations left out). */
    private function nominationRows(array $f): Collection
    {
        $courses = $this->courseNames();

        return DB::table('athletics_nomination_events as ne')
            ->join('athletics_nominations as n', 'n.id', '=', 'ne.nomination_id')
            ->join('athletics_events as e', 'e.id', '=', 'ne.event_id')
            ->join('athletics_drives as d', 'd.id', '=', 'n.drive_id')
            ->join('student_master as sm', 'sm.pk', '=', 'n.student_master_pk')
            ->leftJoin('athletics_house_members as hm', function ($j) {
                $j->on('hm.course_master_pk', '=', 'd.course_master_pk')->on('hm.student_master_pk', '=', 'n.student_master_pk');
            })
            ->leftJoin('athletics_houses as h', 'h.id', '=', 'hm.house_id')
            ->where('e.participation', 'individual')
            ->where('n.status', '<>', 'rejected')
            ->whereIn('d.course_master_pk', $this->coursePks($f['tab']))
            ->when($f['event'], fn ($q, $id) => $q->where('e.id', $id))
            ->when($f['gender'], fn ($q, $g) => $q->where('e.gender', $g))
            ->when($f['house'], fn ($q, $id) => $q->where('h.id', $id))
            ->orderBy('e.name')->orderBy('sm.display_name')
            ->get(['sm.display_name', 'sm.generated_OT_code', 'd.course_master_pk', 'h.name as house_name', 'e.name as event_name', 'e.gender as event_gender'])
            ->each(fn ($r) => $r->course = $courses->get($r->course_master_pk, '—'));
    }

    /* ------------------------------------------------------------------ Fastest Participant */

    public function fastest(Request $request)
    {
        $filters = $this->fastestFilters($request);

        return view('admin.athletics.reports.fastest', [
            'rows' => $this->fastestRows($filters),
            'filters' => $filters,
            'houses' => AthleticsHouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function fastestExport(Request $request, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->fastestRows($this->fastestFilters($request)), [
            'ot' => ['heading' => 'OT Name', 'width' => '20%', 'value' => fn ($r) => $r->label],
            'course' => ['heading' => 'Course', 'width' => '10%', 'value' => fn ($r) => $r->course],
            'batch' => ['heading' => 'Batch', 'width' => '9%', 'value' => fn ($r) => $r->batch],
            'year' => ['heading' => 'Year', 'width' => '8%', 'value' => fn ($r) => $r->year],
            'race' => ['heading' => 'Race', 'width' => '17%', 'value' => fn ($r) => $r->event_name],
            'time' => ['heading' => 'Running Time', 'width' => '12%', 'value' => fn ($r) => static::seconds($r->best)],
            'avg' => ['heading' => 'Average Running Time', 'width' => '14%', 'value' => fn ($r) => static::seconds($r->average)],
            'gender' => ['heading' => 'Gender', 'width' => '10%', 'value' => fn ($r) => $r->gender],
        ], 'Fastest Participant', 'AthleticsFastestParticipant', 'landscape');
    }

    private function fastestFilters(Request $request): array
    {
        $gender = $request->query('gender');

        return [
            'tab' => $request->query('tab') === 'archived' ? 'archived' : 'active',
            'gender' => is_string($gender) && isset(AthleticsEvent::GENDERS[$gender]) ? $gender : null,
            'house' => (int) $request->query('house') ?: null,
        ];
    }

    /**
     * Each OT's best and average time per race, quickest first within a race. Only
     * time-recorded drives count, and only performances that read as seconds.
     */
    private function fastestRows(array $f): Collection
    {
        $courses = $this->courseNames();

        return $this->results(['tab' => $f['tab']])
            ->filter(fn ($r) => $r->student_master_pk && $r->result_recorded_as === 'time' && is_numeric($r->performance))
            ->when($f['gender'], fn ($c, $g) => $c->filter(fn ($r) => AthleticsDrive::normaliseGender($r->ot_gender) === $g))
            ->when($f['house'], fn ($c, $id) => $c->where('house_id', $id))
            ->groupBy(fn ($r) => $r->student_master_pk.'|'.$r->event_id)
            ->map(function (Collection $runs) use ($courses) {
                $times = $runs->map(fn ($r) => (float) $r->performance);
                $latest = $runs->sortByDesc('start_date')->first();

                return (object) [
                    'label' => static::otLabel($latest),
                    'course' => $courses->get($latest->course_master_pk, '—'),
                    'batch' => $latest->batch ?: '—',
                    'year' => $latest->year,
                    'event_name' => $latest->event_name,
                    'best' => $times->min(),
                    'average' => $times->avg(),
                    'gender' => AthleticsEvent::GENDERS[AthleticsDrive::normaliseGender($latest->ot_gender)] ?? '—',
                ];
            })
            ->sortBy([['event_name', 'asc'], ['best', 'asc']])
            ->values();
    }

    public static function seconds($value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').' s';
    }

    /* ------------------------------------------------------------------ Course wise Medal */

    public function courseMedals(Request $request)
    {
        $filters = $this->courseMedalFilters($request);
        $rows = $this->courseMedalRows($filters);

        return view('admin.athletics.reports.course_medals', [
            'rows' => $rows,
            'totals' => $this->sumMedals($rows),
            'filters' => $filters,
            'courses' => $this->courseNames(),
        ]);
    }

    public function courseMedalsExport(Request $request, string $format = 'csv')
    {
        $rows = $this->courseMedalRows($this->courseMedalFilters($request));

        return $this->exportGrid($request, $format, $rows, $this->medalColumns([
            'course' => ['heading' => 'Course', 'width' => '28%', 'value' => fn ($r) => $r->label],
            'year' => ['heading' => 'Year', 'width' => '12%', 'value' => fn ($r) => $r->year],
        ]), 'Course wise Medal', 'AthleticsCourseMedals');
    }

    private function courseMedalFilters(Request $request): array
    {
        return [
            'tab' => $request->query('tab') === 'archived' ? 'archived' : 'active',
            'course' => (int) $request->query('course') ?: null,
        ];
    }

    /** Every course with an active drive, medal counts zero where nothing was won. */
    private function courseMedalRows(array $f): Collection
    {
        $courses = $this->courseNames();
        $won = $this->results(['tab' => $f['tab'], 'course' => $f['course']])->groupBy('course_master_pk');

        return AthleticsDrive::where('status', 'active')
            ->whereIn('course_master_pk', $this->coursePks($f['tab']))
            ->when($f['course'], fn ($q, $c) => $q->where('course_master_pk', $c))
            ->get(['course_master_pk', 'start_date'])
            ->groupBy('course_master_pk')
            ->map(fn (Collection $drives, $pk) => (object) ([
                'label' => $courses->get($pk, '—'),
                'year' => (int) $drives->max('start_date')?->year,
            ] + $this->tally($won->get($pk, collect()))))
            ->sortBy([['year', 'desc'], ['label', 'asc']])
            ->values();
    }

    /* ------------------------------------------------------------------ House wise Champion */

    public function houses()
    {
        $rows = $this->houseRows();

        return view('admin.athletics.reports.houses', ['rows' => $rows, 'totals' => $this->sumMedals($rows)]);
    }

    public function housesExport(Request $request, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->houseRows(), $this->medalColumns([
            'house' => ['heading' => 'House', 'width' => '40%', 'value' => fn ($r) => $r->label],
        ]), 'House wise Champion', 'AthleticsHouseChampion');
    }

    public function house(AthleticsHouse $house)
    {
        $rows = $this->houseYearRows($house);

        return view('admin.athletics.reports.house', ['house' => $house, 'rows' => $rows, 'totals' => $this->sumMedals($rows)]);
    }

    public function houseExport(Request $request, AthleticsHouse $house, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->houseYearRows($house), $this->medalColumns([
            'year' => ['heading' => 'Year', 'width' => '40%', 'value' => fn ($r) => $r->label],
        ]), $house->name.' House Champion', 'AthleticsHouseChampion'.$house->id);
    }

    public function houseList(Request $request, AthleticsHouse $house, int $year)
    {
        $medal = $this->medalFilter($request);

        return view('admin.athletics.reports.house_list', [
            'house' => $house, 'year' => $year, 'medal' => $medal,
            'rows' => $this->houseWins($house, $year, $medal),
        ]);
    }

    public function houseListExport(Request $request, AthleticsHouse $house, int $year, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, $this->houseWins($house, $year, $this->medalFilter($request)), [
            'code' => ['heading' => 'Event Code', 'width' => '20%', 'value' => fn ($r) => static::eventCode($r->event_id)],
            'event' => ['heading' => 'Event Name', 'width' => '50%', 'value' => fn ($r) => $r->event_name],
            'medal' => ['heading' => 'Medal', 'width' => '30%', 'value' => fn ($r) => $r->medal_label],
        ], "{$house->name} {$year} Champion List", 'AthleticsHouseChampion'.$house->id.'-'.$year);
    }

    /** Every house that has a result or is active, by medals won. */
    private function houseRows(): Collection
    {
        $won = $this->results([])->whereNotNull('house_id')->groupBy('house_id');

        return AthleticsHouse::where(fn ($q) => $q->where('status', 1)->orWhereIn('id', $won->keys()))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn ($h) => (object) (['id' => $h->id, 'label' => $h->name] + $this->tally($won->get($h->id, collect()))))
            ->sort(fn ($a, $b) => [$b->gold, $b->silver, $b->bronze, $a->label] <=> [$a->gold, $a->silver, $a->bronze, $b->label])
            ->values();
    }

    private function houseYearRows(AthleticsHouse $house): Collection
    {
        return $this->results([])->where('house_id', $house->id)
            ->groupBy('year')
            ->map(fn (Collection $lines, $year) => (object) (['label' => (int) $year] + $this->tally($lines)))
            ->sortByDesc('label')
            ->values();
    }

    /** The house's medal lines in a year, optionally one medal only. */
    private function houseWins(AthleticsHouse $house, int $year, ?string $medal): Collection
    {
        return $this->results([])
            ->filter(fn ($r) => (int) $r->house_id === $house->id && $r->year === $year && isset(self::MEDALS[$r->position]))
            ->when($medal, fn ($c, $m) => $c->filter(fn ($r) => self::MEDALS[$r->position] === $m))
            ->sortBy([['position', 'asc'], ['event_name', 'asc']])
            ->values();
    }

    private function medalFilter(Request $request): ?string
    {
        $medal = $request->query('medal');

        return is_string($medal) && in_array($medal, self::MEDALS, true) ? $medal : null;
    }

    public static function eventCode($eventId): string
    {
        return 'EV-'.str_pad((string) $eventId, 3, '0', STR_PAD_LEFT);
    }

    /* ------------------------------------------------------------------ shared */

    /**
     * Result lines with what every report needs. $f: tab (course lifecycle),
     * course (pk). Adds year (drive start) and medal_label (Medal Master name,
     * else the position's medal).
     */
    private function results(array $f): Collection
    {
        return DB::table('athletics_results as r')
            ->join('athletics_drives as d', 'd.id', '=', 'r.drive_id')
            ->join('athletics_events as e', 'e.id', '=', 'r.event_id')
            ->leftJoin('athletics_houses as h', 'h.id', '=', 'r.house_id')
            ->leftJoin('athletics_medals as m', 'm.id', '=', 'r.medal_id')
            ->leftJoin('student_master as sm', 'sm.pk', '=', 'r.student_master_pk')
            ->when(isset($f['tab']), fn ($q) => $q->whereIn('d.course_master_pk', $this->coursePks($f['tab'])))
            ->when($f['course'] ?? null, fn ($q, $c) => $q->where('d.course_master_pk', $c))
            ->get([
                'r.id', 'r.drive_id', 'r.event_id', 'r.position', 'r.student_master_pk', 'r.house_id', 'r.performance', 'r.points',
                'd.course_master_pk', 'd.start_date', 'd.result_recorded_as', 'd.form_title',
                'e.name as event_name', 'h.name as house_name', 'm.name as medal_name',
                'sm.display_name', 'sm.generated_OT_code', 'sm.gender as ot_gender', 'sm.batch',
            ])
            ->each(function ($r) {
                $r->position = (int) $r->position;
                $r->points = (float) $r->points;
                $r->year = (int) substr((string) $r->start_date, 0, 4);
                $r->medal_label = $r->medal_name ?: (isset(self::MEDALS[$r->position]) ? ucfirst(self::MEDALS[$r->position]) : '—');
            });
    }

    /** gold / silver / bronze / total / points over result lines. */
    private function tally(Collection $lines): array
    {
        $count = fn (int $pos) => $lines->where('position', $pos)->count();
        [$g, $s, $b] = [$count(1), $count(2), $count(3)];

        return ['gold' => $g, 'silver' => $s, 'bronze' => $b, 'total' => $g + $s + $b, 'points' => (float) $lines->sum('points')];
    }

    private function sumMedals(Collection $rows): object
    {
        return (object) collect(['gold', 'silver', 'bronze', 'total'])->mapWithKeys(fn ($k) => [$k => $rows->sum($k)])->all();
    }

    /** $lead columns, then Gold / Silver / Bronze / Total Medals. */
    private function medalColumns(array $lead): array
    {
        $col = fn ($heading, $key) => ['heading' => $heading, 'width' => '15%', 'align' => 'center', 'value' => fn ($r) => (int) $r->{$key}];

        return $lead + [
            'gold' => $col('Gold', 'gold'),
            'silver' => $col('Silver', 'silver'),
            'bronze' => $col('Bronze', 'bronze'),
            'total' => $col('Total Medals', 'total'),
        ];
    }

    /** Course pks of a lifecycle tab, the way Result Entry splits Active / Archived. */
    private function coursePks(string $tab): Collection
    {
        return CourseMaster::query()
            ->when($tab === 'archived', fn ($q) => $q->archived(), fn ($q) => $q->activeRunning())
            ->pluck('pk');
    }

    /** pk => label for every course that has a drive. */
    private function courseNames(): Collection
    {
        return CourseMaster::whereIn('pk', AthleticsDrive::distinct()->pluck('course_master_pk'))
            ->orderBy('course_name')
            ->get(['pk', 'course_name', 'couse_short_name'])
            ->mapWithKeys(fn ($c) => [$c->pk => static::courseLabel($c)]);
    }
}
