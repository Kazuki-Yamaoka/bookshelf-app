<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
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
     * 期日を経過した読書計画のステータスが自動的に更新される
     */
    public function test_overdue_reading_plans_status_is_updated_automatically(): void
    {
        $now = CarbonImmutable::parse('2026-12-04 08:00:00');
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create();

        $overduePlan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => '2026-12-03',
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertSame(ReadingPlanStatus::Overdue, $overduePlan->fresh()->status);
    }

    /**
     * リマインダー通知の条件を満たす計画に対して通知レコードが作成される
     */
    public function test_reminder_notifications_are_created_for_matching_plans(): void
    {
        $now = CarbonImmutable::parse('2026-12-04 08:00:00');
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create(['title' => '通知対象の本']);

        // 3日後（2026-12-07）→ three_days_before
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => '2026-12-07',
            'status' => ReadingPlanStatus::InProgress,
        ]);

        // 当日（2026-12-04）→ on_due_date
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => '2026-12-04',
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
     * 条件を満たさない計画や完了済み計画には不要な通知が作成されない
     */
    public function test_no_unnecessary_notifications_created_for_non_matching_or_completed_plans(): void
    {
        $now = CarbonImmutable::parse('2026-12-04 08:00:00');
        CarbonImmutable::setTestNow($now);

        $user = User::factory()->create();
        $book = Book::factory()->create();

        // 完了済み（期日当日でも通知不要）
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => '2026-12-04',
            'status' => ReadingPlanStatus::Completed,
        ]);

        // 1日後（対象外）
        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'target_date' => '2026-12-05',
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * 対象データ0件でバッチを実行してもエラーにならず正常終了する
     */
    public function test_batch_succeeds_with_zero_target_plans(): void
    {
        $this->artisan('reading-plans:process-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
    }
}
