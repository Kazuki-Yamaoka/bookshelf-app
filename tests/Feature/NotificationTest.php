<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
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
                'title' => '本日が読書計画の期日です',
                'body' => '「テスト書籍」の期日は本日です。',
            ],
            'read_at' => null,
        ]);

        $this->actingAs($user)
            ->get('/notifications')
            ->assertOk()
            ->assertSee('本日が読書計画の期日です');

        $this->actingAs($user)
            ->post("/notifications/{$notification->id}/read")
            ->assertRedirect('/notifications')
            ->assertSessionHas('success', '通知を既読にしました');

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
}
