<?php

namespace Database\Seeders;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ReadingPlanSeeder extends Seeder
{
    public function run(): void
    {
        $taro = User::query()->where('name', '山田太郎')->first() ?? User::query()->first();
        $hanako = User::query()->where('name', '鈴木花子')->first()
            ?? User::query()->when($taro, fn ($q) => $q->where('id', '!=', $taro->id))->first();

        $books = Book::query()->orderBy('id')->take(6)->get();

        if (! $taro || ! $hanako || $books->count() < 6) {
            return;
        }

        $today = Carbon::today();
        $inProgressValue = class_exists(ReadingPlanStatus::class)
            ? ReadingPlanStatus::InProgress->value
            : 'in_progress';
        $completedValue = class_exists(ReadingPlanStatus::class)
            ? ReadingPlanStatus::Completed->value
            : 'completed';

        $plans = [
            // 1. 山田太郎：3日前リマインダー対象
            [
                'user_id' => $taro->id,
                'book_id' => $books[0]->id,
                'target_date' => $today->copy()->addDays(3)->toDateString(),
                'status' => $inProgressValue,
                'completed_at' => null,
            ],
            // 2. 山田太郎：当日リマインダー対象
            [
                'user_id' => $taro->id,
                'book_id' => $books[1]->id,
                'target_date' => $today->copy()->toDateString(),
                'status' => $inProgressValue,
                'completed_at' => null,
            ],
            // 3. 山田太郎：バッチで Auto-expire 化 + 3日後再エンゲージメント対象
            [
                'user_id' => $taro->id,
                'book_id' => $books[2]->id,
                'target_date' => $today->copy()->subDays(3)->toDateString(),
                'status' => $inProgressValue,
                'completed_at' => null,
            ],
            // 4. 山田太郎：リマインダー対象外（7日後）
            [
                'user_id' => $taro->id,
                'book_id' => $books[3]->id,
                'target_date' => $today->copy()->addDays(7)->toDateString(),
                'status' => $inProgressValue,
                'completed_at' => null,
            ],
            // 5. 山田太郎：完了済み
            [
                'user_id' => $taro->id,
                'book_id' => $books[4]->id,
                'target_date' => $today->copy()->subDays(10)->toDateString(),
                'status' => $completedValue,
                'completed_at' => $today->copy()->subDays(5),
            ],
            // 6. 鈴木花子：他ユーザー認可テスト用（ID 6 想定）
            [
                'user_id' => $hanako->id,
                'book_id' => $books[5]->id,
                'target_date' => $today->copy()->addDays(5)->toDateString(),
                'status' => $inProgressValue,
                'completed_at' => null,
            ],
        ];

        foreach ($plans as $plan) {
            ReadingPlan::query()->create($plan);
        }
    }
}
