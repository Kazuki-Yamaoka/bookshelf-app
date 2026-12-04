<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 所有者以外のアクセス制限（403）や外部キー制約（CASCADE / RESTRICT）などのエッジケースを検証するテスト
 */
class EdgeCaseAndConstraintTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 所有者以外のユーザーが読書計画・レビュー・書籍の更新/削除/完了操作を行った際に403になるか確認
     */
    public function test_forbidden_is_returned_when_non_owner_accesses_restricted_actions(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create();

        $book = Book::factory()->create([
            'user_id' => $owner->id,
        ]);

        $review = Review::factory()->create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
        ]);

        $plan = ReadingPlan::factory()->create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'target_date' => now()->addDays(5)->toDateString(),
            'status' => ReadingPlanStatus::InProgress,
        ]);

        // 読書計画の認可NG（編集・更新・削除・完了）
        $this->actingAs($otherUser)->get("/reading-plans/{$plan->id}/edit")->assertForbidden();
        $this->actingAs($otherUser)->put("/reading-plans/{$plan->id}", [
            'book_id' => $book->id,
            'target_date' => now()->addDays(7)->toDateString(),
            'status' => ReadingPlanStatus::InProgress->value,
        ])->assertForbidden();
        $this->actingAs($otherUser)->delete("/reading-plans/{$plan->id}")->assertForbidden();
        $this->actingAs($otherUser)->post("/reading-plans/{$plan->id}/complete")->assertForbidden();

        // レビューの更新・削除ルートが存在する場合は認可NG（403）を確認
        if (Route::has('reviews.update')) {
            $this->actingAs($otherUser)->put(route('reviews.update', $review), [
                'rating' => 1,
                'comment' => '不正更新',
            ])->assertForbidden();
        }
        if (Route::has('reviews.destroy')) {
            $this->actingAs($otherUser)->delete(route('reviews.destroy', $review))->assertForbidden();
        }

        // 書籍の更新・削除ルートが存在する場合は認可NG（403）を確認
        if (Route::has('books.update')) {
            $this->actingAs($otherUser)->put(route('books.update', $book), [
                'title' => '不正更新タイトル',
                'author' => $book->author,
                'isbn' => $book->isbn,
                'published_date' => $book->published_date?->format('Y-m-d') ?? now()->subDay()->toDateString(),
                'description' => $book->description,
                'image_url' => $book->image_url,
                'genres' => [$genre->id],
            ])->assertForbidden();
        }
        if (Route::has('books.destroy')) {
            $this->actingAs($otherUser)->delete(route('books.destroy', $book))->assertForbidden();
        }
    }

    /**
     * 書籍削除時に中間テーブル（book_genre）の関連レコードがCASCADE削除されるか確認
     */
    public function test_cascade_delete_works_on_pivot_tables_when_parent_is_deleted(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $genre = Genre::factory()->create();

        // Eloquent のリレーション経由で中間テーブルへ紐付け
        $book->genres()->attach($genre->id);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $genre->id,
        ]);

        // 書籍削除時に book_genre レコードが CASCADE 削除されること
        $book->delete();

        $this->assertDatabaseMissing('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $genre->id,
        ]);
    }

    /**
     * 書籍に紐づくジャンルを削除しようとした際、book_genre.genre_id のRESTRICT制約で弾かれるか確認
     */
    public function test_book_genre_genre_id_restrict_prevents_deleting_genre_in_use(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $genre = Genre::factory()->create();

        // Eloquent のリレーション経由で中間テーブルへ紐付け
        $book->genres()->attach($genre->id);

        $this->expectException(QueryException::class);

        $genre->delete();
    }
}