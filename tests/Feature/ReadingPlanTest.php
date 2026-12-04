<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーは /reading-plans アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_is_redirected_to_login_when_accessing_reading_plans(): void
    {
        $response = $this->get('/reading-plans');

        $response->assertRedirect('/login');
    }

    /**
     * ログインユーザーの読書計画一覧が表示され、?status= による絞り込みが機能する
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

        // 一覧全件表示
        $this->actingAs($user)
            ->get('/reading-plans')
            ->assertOk()
            ->assertSee('進行中の本')
            ->assertSee('完了済みの本');

        // status=in_progress で絞り込み
        $this->actingAs($user)
            ->get('/reading-plans?status=' . ReadingPlanStatus::InProgress->value)
            ->assertOk()
            ->assertSee('進行中の本')
            ->assertDontSee('完了済みの本');
    }

    /**
     * 他ユーザーの読書計画は表示されない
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
     * 書籍選択・期日等の入力不備がある場合、バリデーションエラーが表示される
     */
    public function test_creating_reading_plan_fails_with_validation_errors_on_invalid_input(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from('/reading-plans/create')
            ->post('/reading-plans', [
                'book_id' => '',
                'target_date' => now()->subDay()->toDateString(), // 過去日はエラー想定
            ]);

        $response->assertRedirect('/reading-plans/create')
            ->assertSessionHasErrors(['book_id', 'target_date']);
    }

    /**
     * 正常入力で読書計画が作成され、成功フラッシュメッセージが表示される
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
            ->assertSessionHas('success', '読書計画を作成しました');

        $this->assertDatabaseHas('reading_plans', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'status' => ReadingPlanStatus::InProgress->value,
        ]);
    }

    /**
     * 計画の完了操作を行うとステータスが更新され、成功フラッシュメッセージが表示される
     */
    public function test_owner_can_complete_reading_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'status' => ReadingPlanStatus::InProgress,
            'completed_at' => null,
        ]);

        $response = $this->actingAs($user)
            ->post("/reading-plans/{$plan->id}/complete");

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を完了にしました');

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertNotNull($plan->completed_at);
    }

    /**
     * 所有者以外のユーザーが他人の読書計画を編集・削除・完了操作しようとした場合、ポリシーにより拒否される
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
     * 所有者本人が期日等を更新すると計画情報が更新され、成功フラッシュメッセージが表示される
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
            ->assertSessionHas('success', '読書計画を更新しました');

        $this->assertDatabaseHas('reading_plans', [
            'id' => $plan->id,
            'target_date' => $newDate . ' 00:00:00',
        ]);
    }

    /**
     * 所有者本人が読書計画を削除すると削除され、成功フラッシュメッセージが表示される
     */
    public function test_owner_can_delete_reading_plan(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->delete("/reading-plans/{$plan->id}");

        $response->assertRedirect('/reading-plans')
            ->assertSessionHas('success', '読書計画を削除しました');

        $this->assertDatabaseMissing('reading_plans', [
            'id' => $plan->id,
        ]);
    }
}
