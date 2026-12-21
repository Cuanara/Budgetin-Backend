<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Gaji', 'type' => 'income'],
            ['name' => 'Uang Saku', 'type' => 'income'],
            ['name' => 'Bonus', 'type' => 'income'],

            ['name' => 'Makan', 'type' => 'expense'],
            ['name' => 'Transportasi', 'type' => 'expense'],
            ['name' => 'Belanja', 'type' => 'expense'],
            ['name' => 'Tagihan', 'type' => 'expense'],
            ['name' => 'Pendidikan', 'type' => 'expense'],
            ['name' => 'Kesehatan', 'type' => 'expense'],
            ['name' => 'Hiburan', 'type' => 'expense'],
        ];

        $hasUserId = Schema::hasColumn('categories', 'user_id');

        foreach ($categories as $category) {
            $attributes = [
                'name' => $category['name'],
                'type' => $category['type'],
            ];

            if ($hasUserId) {
                $attributes['user_id'] = null;
            }

            Category::firstOrCreate($attributes);
        }
    }
}
