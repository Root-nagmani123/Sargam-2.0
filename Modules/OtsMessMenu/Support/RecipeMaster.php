<?php

namespace Modules\OtsMessMenu\Support;

use Illuminate\Support\Facades\DB;

class RecipeMaster
{
    /** Finds a recipe by its displayed name, including older rows stored as Tagify JSON. */
    public static function findPk(string $name): ?int
    {
        $normalized = mb_strtolower(trim($name));
        $exact = DB::table('mess_recipe_master')->whereRaw('LOWER(TRIM(recipe_name)) = ?', [$normalized])->value('pk');
        if ($exact) {
            return (int) $exact;
        }

        $pattern = '%' . addcslashes(trim($name), '%_\\') . '%';
        foreach (DB::table('mess_recipe_master')->where('recipe_name', 'like', $pattern)->get(['pk', 'recipe_name']) as $candidate) {
            $names = RecipeNames::parse($candidate->recipe_name);
            // Never match a legacy row that holds several recipes.
            if ($names->count() === 1 && mb_strtolower(trim($names->first())) === $normalized) {
                return (int) $candidate->pk;
            }
        }

        return null;
    }
}
