<?php

namespace App\Services;

use App\Models\DailyMenu;
use App\Models\MenuTemplate;
use App\Models\MenuTemplateMeal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuTemplateService
{
    public function all()
    {
        return MenuTemplate::with('meals')->orderBy('template_name')->get();
    }

    public function create(User $user, array $data): MenuTemplate
    {
        return MenuTemplate::create([
            'template_name' => $data['template_name'],
            'description' => $data['description'] ?? null,
            'created_by' => $user->id,
        ]);
    }

    public function addMeal(MenuTemplate $template, array $data): MenuTemplateMeal
    {
        return $template->meals()->create($data);
    }

    public function delete(MenuTemplate $template): void
    {
        DB::transaction(function () use ($template) {
            $template->meals()->delete();
            $template->delete();
        });
    }

    public function apply(MenuTemplate $template, string $startDate, User $user): int
    {
        if ($template->meals->isEmpty()) {
            throw ValidationException::withMessages([
                'template' => 'Mẫu thực đơn chưa có món để áp dụng.',
            ]);
        }

        $start = Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay();

        return DB::transaction(function () use ($template, $start, $user) {
            $applied = 0;
            foreach ($template->meals as $meal) {
                $date = $start->copy()->addDays((($meal->day_of_week - $start->dayOfWeek) + 7) % 7);
                $menu = DailyMenu::firstOrNew(['menu_date' => $date->toDateString()]);
                if (! $menu->exists) {
                    $menu->approval_status = 'draft';
                    $menu->created_by = $user->id;
                }
                $prefix = $meal->shift;
                $menu->{$prefix} = $meal->meal_name;
                $menu->{$prefix.'_image_url'} = $meal->image_url;
                $menu->{$prefix.'_calories'} = $meal->calories;
                $menu->{$prefix.'_protein_g'} = $meal->protein_g;
                $menu->{$prefix.'_carbs_g'} = $meal->carbs_g;
                $menu->{$prefix.'_fat_g'} = $meal->fat_g;
                $menu->save();
                $applied++;
            }

            return $applied;
        });
    }
}
