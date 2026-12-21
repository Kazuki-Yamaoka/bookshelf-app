<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

class ReadingPlanBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * [日次バッチ処理]
     * 期日を経過した未完了の読書計画のステータスが reading-plans:mark-expired により
     * 自動的に期限切れ（Expired）へ更新されることを確認する
     */
    public function test_overdue_reading_plans_status_is_updated_automatically(): void
    {
        $now = CarbonImmutable::now()->startOfDay()->addHours(8);
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create();

        // 昨日が期日の進行中計画 → 期限切れ（Expired）に更新される想定
        $overduePlan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->subDay()->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        // 今日が期日の進行中計画 → まだ期限切れではないため InProgress のまま維持される想定
        $todayPlan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->artisan('reading-plans:mark-expired')
            ->assertExitCode(0);

        $this->assertSame(ReadingPlanStatus::Expired, $overduePlan->fresh()->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $todayPlan->fresh()->status);
    }

    /**
     * [日次バッチ処理]
     * リマインダー通知の条件（3日後・当日など）を満たす計画に対して
     * 通知レコードが作成されることを確認する
     */
    public function test_reminder_notifications_are_created_for_matching_plans(): void
    {
        $now = CarbonImmutable::now()->startOfDay()->addHours(20);
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => '通知対象の本']);

        // 3日後 → three_days_before
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        // 当日 → on_due_date
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 2);

        $timings = DatabaseNotification::query()
            ->pluck('data')
            ->map(fn ($data) => is_array($data) ? ($data['timing'] ?? null) : (json_decode($data, true)['timing'] ?? null))
            ->all();

        $this->assertContains('three_days_before', $timings);
        $this->assertContains('on_due_date', $timings);
    }

    /**
     * [日次バッチ処理]
     * 通知対象外の日付の計画や完了済み計画には不要な通知が作成されないことを確認する
     */
    public function test_no_unnecessary_notifications_created_for_non_matching_or_completed_plans(): void
    {
        $now = CarbonImmutable::now()->startOfDay()->addHours(20);
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create();

        // 完了済み（期日当日でも通知不要）
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->toDateString(),
            'status' => ReadingPlanStatus::Completed,
        ]);

        // 1日後（3日後・当日・3日後のいずれにも該当しないため対象外）
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => $now->addDay()->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * [日次バッチ処理]
     * 対象データ0件でバッチを実行してもエラーにならず正常終了することを確認する
     */
    public function test_batch_succeeds_with_zero_target_plans(): void
    {
        $this->artisan('reading-plans:mark-expired')
            ->assertExitCode(0);

        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * Console\Kernel に読書計画バッチ（期限切れ更新・リマインダー通知）のスケジュールが正しく登録されているか確認
     */
    public function test_reading_plan_batch_schedules_are_registered_in_kernel(): void
    {
        // Arrange: アプリケーションコンテナから Schedule インスタンスを取得
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        // Act: MarkExpiredReadingPlans と ProcessReadingPlanReminders のスケジュールイベントを検索
        $markExpiredEvent = $events->first(function ($event) {
            return str_contains((string) $event->command, 'reading-plans:mark-expired')
                || str_contains((string) $event->command, 'MarkExpiredReadingPlans');
        });

        $reminderEvent = $events->first(function ($event) {
            return str_contains((string) $event->command, 'reading-plans:process-reminders')
                || str_contains((string) $event->command, 'ProcessReadingPlanReminders');
        });

        // Assert: 両コマンドが登録されており、それぞれ毎日 00:00（0 0 * * *）と毎日 20:00（0 20 * * *）になっていることを確認
        $this->assertNotNull($markExpiredEvent, 'MarkExpiredReadingPlans のスケジュールが登録されていません。');
        $this->assertSame('0 0 * * *', $markExpiredEvent->getExpression());

        $this->assertNotNull($reminderEvent, 'ProcessReadingPlanReminders のスケジュールが登録されていません。');
        $this->assertSame('0 20 * * *', $reminderEvent->getExpression());
    }
}
