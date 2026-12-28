<?php

namespace App\Http\Controllers\Admin\Athletics;

use App\Models\Athletics\AthleticsMedal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Medal Master: a medal's marks are the points a result line gets for it. */
class MedalController extends AthleticsController
{
    public function index()
    {
        return view('admin.athletics.medals.index', [
            'medals' => AthleticsMedal::orderByDesc('marks')->get(),
            // A result references the medal by foreign key, so Delete is refused for these.
            'inUse' => DB::table('athletics_results')->whereNotNull('medal_id')->distinct()->pluck('medal_id')->flip(),
        ]);
    }

    public function store(Request $request)
    {
        AthleticsMedal::create($this->validated($request) + ['created_by' => Auth::id()]);

        return back()->with('success', 'Medal created successfully.');
    }

    public function update(Request $request, AthleticsMedal $medal)
    {
        $medal->update($this->validated($request));

        return back()->with('success', 'Medal updated successfully.');
    }

    public function destroy(AthleticsMedal $medal)
    {
        if (DB::table('athletics_results')->where('medal_id', $medal->id)->exists()) {
            return back()->with('error', 'This medal is used in a result and cannot be deleted. Deactivate it instead.');
        }

        $medal->delete();

        return back()->with('success', 'Medal deleted successfully.');
    }

    public function export(Request $request, string $format = 'csv')
    {
        return $this->exportGrid($request, $format, AthleticsMedal::orderByDesc('marks')->get(), [
            'sno' => $this->snoColumn(),
            'name' => ['heading' => 'Medal Name', 'width' => '40%', 'value' => fn ($r) => $r->name],
            'marks' => ['heading' => 'Marks for Medal', 'width' => '28%', 'align' => 'center', 'value' => fn ($r) => (int) $r->marks],
            'status' => $this->statusColumn(),
        ], 'Medal Master', 'AthleticsMedalMaster');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:50',
            'marks' => 'required|integer|min:0|max:9999',
            'status' => 'required|in:0,1',
        ]);
    }
}
