<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * [読書計画情報一覧取得機能]
     * 未認証ユーザーが /reading-plans にアクセスした際、ログイン画面へリダイレクトされることを確認する
     */
    public function test_guest_is_redirected_to_login_when_accessing_reading_plans(): void
    {
        $response = $this->get('/reading-plans');

        $response->assertRedirect('/login');
    }

    /**
     * [読書計画情報一覧取得機能]
     * ログインユーザーの読書計画一覧が表示され、?status= クエリによるステータス絞り込みが機能することを確認する
     */
    public function test_authenticated_user_can_view_and_filter_own_reading_plans(): void
    {
        $user = User::factory()->create();
        $inProgressBook = Book::factory()->create(['title' => '進行中の本']);
        $completedBook = Book::factory()->create(['title' => '完了済みの本']);

        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $inProgressBook->id,
            'target_date' => now()->addDays(5)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $completedBook->id,
            'target_date' => now()->addDays(2)->toDateString(),
            'status' => ReadingPlanStatus::Completed,
            'completed_at' => now(),
        ]);

        // 一覧全件表示の確認
        $this->actingAs($user)
            ->get('/reading-plans')
            ->assertOk()
            ->assertSee('進行中の本')
            ->assertSee('完了済みの本');

        // status=in_progress での絞り込み確認
        $this->actingAs($user)
            ->get('/reading-plans?status='.ReadingPlanStatus::InProgress->value)
            ->assertOk()
            ->assertSee('進行中の本')
            ->assertDontSee('完了済みの本');
    }

    /**
     * [読書計画情報一覧取得機能]
     * 他ユーザーが作成した読書計画は、ログインユーザーの一覧に表示されないことを確認する
     */
    public function test_other_users_reading_plans_are_not_displayed(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherBook = Book::factory()->create(['title' => '他人の計画の本']);

        ReadingPlan::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $otherBook->id,
            'target_date' => now()->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->actingAs($user)
            ->get('/reading-plans')
            ->assertOk()
            ->assertDontSee('他人の計画の本');
    }

    /**
     * [読書計画情報一覧取得機能]
     * reading-plans:mark-expired コマンドが、今日を基準に期日を過ぎた未完了の計画のみを
     * 期限切れ（Expired）に更新し、完了済みや当日・未来の計画は変更しないことを確認する
     */
    public function test_mark_expired_command_updates_only_overdue_non_completed_plans(): void
    {
        $baseNow = Carbon::now()->startOfDay()->addHours(12);
        Carbon::setTestNow($baseNow);

        try {
            $user = User::factory()->create();

            // 昨日（今日より前）かつ進行中 → Expired に更新される想定
            $overduePlan = ReadingPlan::factory()->create([
                'user_id' => $user->id,
                'target_date' => now()->subDay()->toDateString(),
                'status' => ReadingPlanStatus::InProgress,
            ]);

            // 昨日（今日より前）でも完了済み → Completed のまま維持される想定
            $completedOverduePlan = ReadingPlan::factory()->create([
                'user_id' => $user->id,
                'target_date' => now()->subDays(3)->toDateString(),
                'status' => ReadingPlanStatus::Completed,
                'completed_at' => now()->subDays(3),
            ]);

            // 今日が期日 → まだ期限切れではないため InProgress のまま維持される想定
            $todayPlan = ReadingPlan::factory()->create([
                'user_id' => $user->id,
                'target_date' => now()->toDateString(),
                'status' => ReadingPlanStatus::InProgress,
            ]);

            $this->artisan('reading-plans:mark-expired')
                ->assertExitCode(0);

            $this->assertSame(ReadingPlanStatus::Expired, $overduePlan->fresh()->status);
            $this->assertSame(ReadingPlanStatus::Completed, $completedOverduePlan->fresh()->status);
            $this->assertSame(ReadingPlanStatus::InProgress, $todayPlan->fresh()->status);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * [読書計画作成機能]
     * 書籍未選択や過去日付などの不正入力時に、バリデーションエラーで作成画面へ戻ることを確認する
     */
    public function test_creating_reading_plan_fails_with_validation_errors_on_invalid_input(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from('/reading-plans/create')
            ->post('/reading-plans', [
                'book_id' => '',
                'target_date' => now()->subDay()->toDateString(),
            ]);

        $response->assertRedirect('/reading-plans/create')
            ->assertSessionHasErrors(['book_id', 'target_date']);
    }

    /**
     * [読書計画作成機能]
     * 今日以降の有効な期日と書籍を指定して作成した場合、進行中（InProgress）で登録され
     * 成功フラッシュメッセージが表示されることを確認する
     */
    public function test_authenticated_user_can_create_reading_plan(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $targetDate = now()->addWeek()->toDateString();

        $response = $this->actingAs($user)
            ->post('/reading-plans', [
                'book_id' => $book->id,
                'target_date' => $targetDate,
            ]);

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を作成しました。');

        $this->assertDatabaseHas('reading_plans', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'status' => ReadingPlanStatus::InProgress->value,
        ]);
    }

    /**
     * [読書計画作成機能]
     * 計画の完了操作を行うとステータスが Completed になり、completed_at が記録されることを確認する
     */
    public function test_owner_can_complete_reading_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'target_date' => now()->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
            'completed_at' => null,
        ]);

        $response = $this->actingAs($user)
            ->post("/reading-plans/{$plan->id}/complete");

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を完了にしました。');

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertNotNull($plan->completed_at);
    }

    /**
     * [読書計画編集機能]
     * 所有者以外のユーザーが他人の読書計画の編集画面表示・更新・削除・完了操作を行った場合、
     * ポリシーにより 403 Forbidden で拒否されることを確認する
     */
    public function test_non_owner_cannot_edit_update_delete_or_complete_others_reading_plan(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $owner->id,
            'target_date' => now()->addDays(5)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $this->actingAs($otherUser)->get("/reading-plans/{$plan->id}/edit")->assertForbidden();
        $this->actingAs($otherUser)->put("/reading-plans/{$plan->id}", [
            'book_id' => $plan->book_id,
            'target_date' => now()->addDays(10)->toDateString(),
            'status' => ReadingPlanStatus::InProgress->value,
        ])->assertForbidden();
        $this->actingAs($otherUser)->delete("/reading-plans/{$plan->id}")->assertForbidden();
        $this->actingAs($otherUser)->post("/reading-plans/{$plan->id}/complete")->assertForbidden();
    }

    /**
     * [読書計画編集機能]
     * 完了済み（Completed）の読書計画は、所有者本人であっても更新や再完了操作が
     * ポリシーにより 403 Forbidden で拒否され、既存データが維持されることを確認する
     */
    public function test_completed_reading_plan_cannot_be_updated_or_completed(): void
    {
        $user = User::factory()->create();
        $completedAt = now()->subDays(2);
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'target_date' => now()->addDays(5)->toDateString(),
            'status' => ReadingPlanStatus::Completed,
            'completed_at' => $completedAt,
        ]);

        $this->actingAs($user)->put("/reading-plans/{$plan->id}", [
            'book_id' => $plan->book_id,
            'target_date' => now()->addDays(10)->toDateString(),
        ])->assertForbidden();

        $this->actingAs($user)->post("/reading-plans/{$plan->id}/complete")
            ->assertForbidden();

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertSame(
            $completedAt->toDateTimeString(),
            $plan->completed_at?->toDateTimeString()
        );
    }

    /**
     * [読書計画編集機能]
     * 所有者本人が期日を更新すると計画情報が更新され、成功フラッシュメッセージが表示されることを確認する
     */
    public function test_owner_can_update_reading_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'target_date' => now()->addDays(3)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        $newDate = now()->addDays(14)->toDateString();

        $response = $this->actingAs($user)
            ->put("/reading-plans/{$plan->id}", [
                'book_id' => $plan->book_id,
                'target_date' => $newDate,
                'status' => ReadingPlanStatus::InProgress->value,
            ]);

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を更新しました。');

        $this->assertDatabaseHas('reading_plans', [
            'id' => $plan->id,
            'target_date' => $newDate.' 00:00:00',
        ]);
    }

    /**
     * [読書計画編集機能]
     * 期限切れ（Expired）の読書計画を今日以降の日付に更新した場合、
     * ステータスが進行中（InProgress）に戻り、新しい期日が保存されることを確認する
     */
    public function test_updating_expired_reading_plan_to_future_or_today_restores_in_progress(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'target_date' => now()->subDays(3)->toDateString(),
            'status' => ReadingPlanStatus::Expired,
        ]);

        $futureDate = now()->addDays(7)->toDateString();

        $response = $this->actingAs($user)
            ->put("/reading-plans/{$plan->id}", [
                'book_id' => $plan->book_id,
                'target_date' => $futureDate,
            ]);

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を更新しました。');

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
        $this->assertSame($futureDate, $plan->target_date->toDateString());
    }

    /**
     * [読書計画編集機能]
     * 所有者本人が読書計画を削除するとDBから削除され、成功フラッシュメッセージが表示されることを確認する
     */
    public function test_owner_can_delete_reading_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'target_date' => now()->addDays(4)->toDateString(),
        ]);

        $response = $this->actingAs($user)
            ->delete("/reading-plans/{$plan->id}");

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を削除しました。');

        $this->assertDatabaseMissing('reading_plans', [
            'id' => $plan->id,
        ]);
    }
}
