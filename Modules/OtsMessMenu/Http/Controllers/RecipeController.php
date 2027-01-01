<?php

namespace Modules\OtsMessMenu\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\OtsMessMenu\Http\Requests\StoreRecipesRequest;
use Modules\OtsMessMenu\Support\RecipeMaster;
use Modules\OtsMessMenu\Support\RecipeNames;

class RecipeController extends Controller
{
    public function recipeSuggestions(Request $request): JsonResponse
    {
        $query = $request->query('q');
        $query = is_string($query) ? trim($query) : '';
        return response()->json(DB::table('mess_recipe_master')
            ->when($query !== '', fn ($builder) => $builder->where('recipe_name', 'like', '%' . addcslashes($query, '%_\\') . '%'))
            ->orderBy('recipe_name')->limit(25)->pluck('recipe_name')
            ->flatMap(fn ($name) => RecipeNames::parse($name))->unique(fn ($name) => mb_strtolower($name))->values());
    }

    public function recipeMaster()
    {
        $recipes = DB::table('mess_recipe_master')->orderBy('recipe_name')->paginate(15)->withQueryString();
        $recipes->getCollection()->transform(function ($recipe) {
            $recipe->recipe_name = RecipeNames::parse($recipe->recipe_name)->implode(', ');
            $recipe->image_url = $recipe->image_path ? url('storage/' . $recipe->image_path) : null;
            return $recipe;
        });
        return view('otsmessmenu::recipes', compact('recipes'));
    }

    public function storeRecipe(StoreRecipesRequest $request)
    {
        $data = $request->validated();

        $added = 0;
        $imagesAdded = 0;
        $skipped = 0;
        foreach ($data['items'] as $index => $item) {
            $name = trim($item['name']);
            $recipeId = RecipeMaster::findPk($name);
            $image = $request->file("items.$index.image");
            if (! $recipeId) {
                $imagePath = $image ? $this->storeRecipeImage($image) : null;
                DB::table('mess_recipe_master')->insert([
                    'recipe_name' => $name, 'image_path' => $imagePath,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $added++;
                if ($imagePath) $imagesAdded++;
                continue;
            }

            $skipped++;
            $existing = DB::table('mess_recipe_master')->where('pk', $recipeId)->first(['image_path']);
            if ($image && ! $existing?->image_path) {
                $imagePath = $this->storeRecipeImage($image);
                DB::table('mess_recipe_master')->where('pk', $recipeId)->update(['image_path' => $imagePath, 'updated_at' => now()]);
                $imagesAdded++;
            }
        }

        $message = $added . ' recipe' . ($added === 1 ? '' : 's') . ' added';
        if ($skipped > 0) {
            $message .= '; ' . $skipped . ' already existed and were skipped';
        }
        if ($imagesAdded > 0) {
            $message .= '; ' . $imagesAdded . ' image' . ($imagesAdded === 1 ? '' : 's') . ' saved';
        }
        return redirect()->route('mess-menu.recipes.index')->with('success', $message . '.');
    }

    private function storeRecipeImage(\Illuminate\Http\UploadedFile $image): string
    {
        $directory = public_path('storage/mess/recipes');
        File::ensureDirectoryExists($directory, 0755, true);
        $extension = strtolower((string) ($image->guessExtension() ?: $image->getClientOriginalExtension()));
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'img';
        $filename = Str::random(40) . '.' . $extension;
        $image->move($directory, $filename);
        return 'mess/recipes/' . $filename;
    }
}
