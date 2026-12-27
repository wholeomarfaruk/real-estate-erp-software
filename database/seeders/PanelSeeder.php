<?php

namespace Database\Seeders;

use App\Models\Panel;
use Illuminate\Database\Seeder;

class PanelSeeder extends Seeder
{
    /**
     * Panels are matched by slug, because the ids differ between databases.
     */
    public function run(): void
    {
        foreach (config('panels') as $slug => $panel) {
            Panel::updateOrCreate(['slug' => $slug], ['name' => $panel['name']]);
        }
    }
}
