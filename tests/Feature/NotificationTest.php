<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーは /notifications アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_is_redirected_to_login_when_accessing_notifications(): void
    {
        $response = $this->get('/notifications');

        $response->assertRedirect('/login');
    }

    /**
     * ログインユーザーの通知一覧が表示され、既読化操作で当該通知が既読になる
     */
    public function test_authenticated_user_can_view_and_mark_own_notification_as_read(): void
    {
        $user = User::factory()->create();

        $notification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ReadingPlanReminder',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => [
                'timing' => 'on_due_date',
                'title' => '読書計画 — 本日が期限',
                'body' => '「テスト書籍」は本日が期限です。読了済みなら完了登録を、もう少し必要なら期限を変更してください。',
            ],
            'read_at' => null,
        ]);

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('読書計画 — 本日が期限');

        $this->actingAs($user)
            ->post("/notifications/{$notification->id}/read")
            ->assertRedirect('/notifications')
            ->assertSessionHas('success', '通知を既読にしました。');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /**
     * 他ユーザーの通知は表示・既読化できない
     */
    public function test_other_users_notifications_cannot_be_viewed_or_marked_read(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $otherNotification = DatabaseNotification::query()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ReadingPlanReminder',
            'notifiable_type' => $otherUser->getMorphClass(),
            'notifiable_id' => $otherUser->getKey(),
            'data' => [
                'timing' => 'three_days_before',
                'title' => '他人の通知タイトル',
                'body' => '他人の通知本文',
            ],
            'read_at' => null,
        ]);

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertDontSee('他人の通知タイトル');

        $this->actingAs($user)
            ->post("/notifications/{$otherNotification->id}/read")
            ->assertNotFound();

        $this->assertNull($otherNotification->fresh()->read_at);
    }

    /**
     * reading-plans:process-reminders コマンドが今日を基準に対象タイミング（3日前・当日・3日後）の
     * 通知を作成し、同日に再実行しても重複作成されないことを確認する
     */
    public function test_process_reminders_command_creates_notifications_without_duplicating(): void
    {
        $baseNow = Carbon::now()->startOfDay()->addHours(20);
        Carbon::setTestNow($baseNow);

        try {
            $user = User::factory()->create();
            $book = Book::factory()->create(['title' => 'リマインダー対象書籍']);

            // 期日3日後 → three_days_before 通知の対象
            $threeDaysBeforePlan = ReadingPlan::factory()->create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'target_date' => now()->addDays(3)->toDateString(),
                'status' => ReadingPlanStatus::InProgress,
            ]);

            // 期日当日 → on_due_date 通知の対象
            $onDueDatePlan = ReadingPlan::factory()->create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'target_date' => now()->toDateString(),
                'status' => ReadingPlanStatus::InProgress,
            ]);

            // 1回目の実行で 2 件作成されること
            $this->artisan('reading-plans:process-reminders')
                ->assertExitCode(0);

            $this->assertCount(2, DatabaseNotification::all());

            $timings = DatabaseNotification::query()
                ->whereIn('data->reading_plan_id', [$threeDaysBeforePlan->id, $onDueDatePlan->id])
                ->get()
                ->pluck('data.timing')
                ->all();

            $this->assertContains('three_days_before', $timings);
            $this->assertContains('on_due_date', $timings);

            // 同日に2回目を実行しても重複作成されないこと
            $this->artisan('reading-plans:process-reminders')
                ->assertExitCode(0);

            $this->assertCount(2, DatabaseNotification::all());
        } finally {
            Carbon::setTestNow();
        }
    }
}
