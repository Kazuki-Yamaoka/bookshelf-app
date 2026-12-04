<?php

namespace App\Console\Commands;

use App\Enums\ReadingPlanStatus;
use App\Models\ReadingPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ProcessReadingPlanReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reading-plans:process-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $today = CarbonImmutable::today();

        DB::beginTransaction();

        try {
            // 1. 完了以外の計画で、期日（target_date）を過ぎたものを期限切れ（Overdue）に更新
            ReadingPlan::query()
                ->where('status', '!=', ReadingPlanStatus::Completed->value)
                ->whereDate('target_date', '<', $today->toDateString())
                ->update([
                    'status' => ReadingPlanStatus::Overdue->value,
                ]);

            // 2. 完了以外の計画を取得し、リマインダー条件に合うものを通知
            $plans = ReadingPlan::query()
                ->with(['user', 'book'])
                ->where('status', '!=', ReadingPlanStatus::Completed->value)
                ->get();

            $createdCount = 0;

            foreach ($plans as $plan) {
                if ($plan->user === null || $plan->target_date === null) {
                    continue;
                }

                $targetDate = CarbonImmutable::parse($plan->target_date)->startOfDay();
                $daysDiff = $today->diffInDays($targetDate, false);
                // daysDiff > 0 : 期日まであと N 日（例: 3 → 期日3日前）
                // daysDiff === 0: 期日当日
                // daysDiff < 0 : 期日を N 日経過（例: -3 → 期日3日後）

                $timing = match (true) {
                    $daysDiff === 3 => 'three_days_before',
                    $daysDiff === 0 => 'on_due_date',
                    $daysDiff === -3 => 'three_days_after',
                    default => null,
                };

                if ($timing === null) {
                    continue;
                }

                // 同じ日に同じ読書計画・同じタイミングで既に通知済みならスキップ（重複防止）
                $alreadyNotifiedToday = DatabaseNotification::query()
                    ->where('notifiable_type', $plan->user->getMorphClass())
                    ->where('notifiable_id', $plan->user->getKey())
                    ->whereDate('created_at', $today->toDateString())
                    ->where('data->reading_plan_id', $plan->id)
                    ->where('data->timing', $timing)
                    ->exists();

                if ($alreadyNotifiedToday) {
                    continue;
                }

                $bookTitle = $plan->book?->title ?? '対象の書籍';
                $dueDateText = $targetDate->format('Y-m-d');

                [$title, $body] = match ($timing) {
                    'three_days_before' => [
                        '読書計画の期日が3日前です',
                        "「{$bookTitle}」の期日（{$dueDateText}）まであと3日です。",
                    ],
                    'on_due_date' => [
                        '本日が読書計画の期日です',
                        "「{$bookTitle}」の期日（{$dueDateText}）は本日です。",
                    ],
                    'three_days_after' => [
                        '読書計画の期日を3日過ぎています',
                        "「{$bookTitle}」の期日（{$dueDateText}）から3日が経過しました。",
                    ],
                };

                DatabaseNotification::query()->create([
                    'id' => (string) Str::uuid(),
                    'type' => 'App\\Notifications\\ReadingPlanReminder',
                    'notifiable_type' => $plan->user->getMorphClass(),
                    'notifiable_id' => $plan->user->getKey(),
                    'data' => [
                        'reading_plan_id' => $plan->id,
                        'timing' => $timing,
                        'title' => $title,
                        'body' => $body,
                    ],
                ]);

                $createdCount++;
            }

            DB::commit();

            $this->info("完了しました。新規通知作成件数: {$createdCount}件");

            return self::SUCCESS;
        } catch (Throwable $e) {
            DB::rollBack();

            $this->error('日次バッチ処理でエラーが発生しました: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
