<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Carbon;

class MealSlots
{
    public const ALL = ['Breakfast', 'Morning', 'Lunch', 'Evening', 'Dinner'];

    /** When today's feedback for this meal opens; the times are in Config/config.php */
    public static function feedbackOpensAt(string $meal): Carbon
    {
        return now()->setTimeFromTimeString(config('otsmessmenu.feedback_opens_at')[$meal]);
    }

    public static function feedbackIsOpen(string $meal): bool
    {
        return now()->gte(self::feedbackOpensAt($meal));
    }
}
