<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Seeder;

class FavoriteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::query()->get();
        $books = Book::query()->get();

        if ($users->isEmpty() || $books->isEmpty()) {
            return;
        }

        foreach ($users as $user) {
            $takeCount = min($books->count(), fake()->numberBetween(3, 5));
            $favoriteBookIds = $books->random($takeCount)->pluck('id')->all();

            $user->favoriteBooks()->syncWithoutDetaching($favoriteBookIds);
        }
    }
}
