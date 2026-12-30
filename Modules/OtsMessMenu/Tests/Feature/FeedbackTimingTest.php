<?php

namespace Modules\OtsMessMenu\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Modules\OtsMessMenu\Http\Requests\StoreFeedbackRequest;
use Modules\OtsMessMenu\Support\MealSlots;
use Tests\TestCase;

/** A meal can be rated only once its time in Config/config.php has passed. */
class FeedbackTimingTest extends TestCase
{
    private function setClock(string $time): void
    {
        $this->travelTo(now()->setTimeFromTimeString($time));
    }

    private function mealError(string $meal): ?string
    {
        $rules = ['meal_slot' => (new StoreFeedbackRequest)->rules()['meal_slot']];

        return Validator::make(['meal_slot' => $meal], $rules)->errors()->first('meal_slot') ?: null;
    }

    public function test_every_meal_has_a_valid_time(): void
    {
        $times = config('otsmessmenu.feedback_opens_at');

        $this->assertSame(MealSlots::ALL, array_keys($times));
        foreach ($times as $time) {
            $this->assertMatchesRegularExpression('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
        }
    }

    public function test_the_server_refuses_feedback_before_the_meal_is_over(): void
    {
        config(['otsmessmenu.feedback_opens_at.Lunch' => '14:30']);

        $this->setClock('14:29:59');
        $this->assertSame('Lunch feedback opens at 02:30 PM.', $this->mealError('Lunch'));
        $this->setClock('14:30');
        $this->assertNull($this->mealError('Lunch'));
        $this->assertNotNull($this->mealError('Supper'));
    }

    public function test_the_page_shows_the_form_only_for_finished_meals(): void
    {
        config(['otsmessmenu.feedback_opens_at' => ['Breakfast' => '10:00', 'Morning' => '12:00', 'Lunch' => '14:30', 'Evening' => '18:00', 'Dinner' => '22:00']]);
        $this->setClock('15:00');
        $this->actingAs(User::where('user_category', '!=', 'S')->orderBy('pk')->firstOrFail());
        $menu = (object) ['pk' => 1, 'course_name' => 'Test course', 'meals' => collect(MealSlots::ALL)->mapWithKeys(fn ($meal) => [$meal => collect(['Dal'])])];

        $html = (string) $this->withViewErrors([])->view('otsmessmenu::today', [
            'menus' => collect([$menu]), 'today' => now()->toDateString(), 'submittedFeedbacks' => collect(),
        ]);

        foreach (['Breakfast' => true, 'Morning' => true, 'Lunch' => true, 'Evening' => false, 'Dinner' => false] as $meal => $open) {
            $this->assertSame($open, str_contains($html, 'name="meal_slot" value="'.$meal.'"'), $meal);
        }
        $this->assertStringContainsString('Feedback opens at 06:00 PM', $html);
        $this->assertStringContainsString('Feedback opens at 10:00 PM', $html);
    }
}
