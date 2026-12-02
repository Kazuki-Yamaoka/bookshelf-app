<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\ReviewLike;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 認証ユーザーがレビューを投稿すると保存され、成功フラッシュメッセージが表示される
     
    public function test_authenticated_user_can_store_review_and_sees_success_message(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->post(route('reviews.store', $book), [
                'rating' => 5,
                'comment' => 'とても参考になる一冊でした',
            ]);

        $response->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを投稿しました');

        $this->assertDatabaseHas('reviews', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => 'とても参考になる一冊でした',
        ]);

        $this->actingAs($user)
            ->get(route('books.show', $book))
            ->assertSee('レビューを投稿しました')
            ->assertSee('とても参考になる一冊でした');
    }
    */

    /**
     * レビュー投稿で必須項目不備や評価範囲外の場合、バリデーションエラーが表示される
     */
    public function test_review_store_fails_with_invalid_or_missing_inputs(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);

        // 未入力
        $this->actingAs($user)
            ->post(route('reviews.store', $book), [
                'rating' => '',
                'comment' => '',
            ])
            ->assertSessionHasErrors(['rating', 'comment']);

        // 評価範囲外（1〜5以外）
        foreach ([0, 6, -1] as $invalidRating) {
            $this->actingAs($user)
                ->post(route('reviews.store', $book), [
                    'rating' => $invalidRating,
                    'comment' => 'コメント内容',
                ])
                ->assertSessionHasErrors('rating');
        }
    }

    /**
     * 未認証ユーザーはレビュー編集画面アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_review_edit(): void
    {
        $review = Review::factory()->create();

        $response = $this->get(route('reviews.edit', $review));

        $response->assertRedirect(route('login'));
    }

    /**
     * 投稿者以外のユーザーが他人のレビューを編集・更新しようとした場合、ポリシーにより拒否される
     */
    public function test_non_author_cannot_edit_or_update_others_review(): void
    {
        $author = User::factory()->create();
        $otherUser = User::factory()->create();
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'rating' => 4,
            'comment' => '元のコメント',
        ]);

        $responseEdit = $this->actingAs($otherUser)
            ->get(route('reviews.edit', $review));
        
        $responseEdit->assertForbidden();

        $responseUpdate = $this->actingAs($otherUser)
            ->put(route('reviews.update', $review), [
                'rating' => 1,
                'comment' => '不正な更新コメント',
            ]);
            
        $responseUpdate->assertForbidden();

        $this->assertDatabaseHas('reviews', [
                'id' => $review->id,
                'rating' => 4,
                'comment' => '元のコメント',
            ]);
    }

    /**
     * 投稿者以外のユーザーが他人のレビューを削除しようとした場合、ポリシーにより拒否される
    */
    public function test_non_author_cannot_delete_others_review(): void
    {
        $author = User::factory()->create();
        $otherUser = User::factory()->create();
        $review = Review::factory()->create(['user_id' => $author->id]);

        $response = $this->actingAs($otherUser)
            ->delete(route('reviews.destroy', $review));

        $response->assertForbidden();

        $this->assertDatabaseHas('reviews', ['id' => $review->id]);
    }

    /**
     * 投稿者本人が編集画面を開くと既存の rating / comment が初期値表示される
    */
    public function test_author_sees_existing_rating_and_comment_on_review_edit(): void
    {
        $author = User::factory()->create();
        $book = Book::factory()->create(['title' => '対象書籍タイトル']);
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
            'rating' => 4,
            'comment' => '編集前の感想テキスト',
        ]);

        $response = $this->actingAs($author)->get(route('reviews.edit', $review));

        $response->assertOk()
            ->assertSee($book->title)
            ->assertSee('編集前の感想テキスト')
            ->assertSee('value="4"', false);
    }

    /**
     * 投稿者本人が正常入力でレビューを更新すると更新され、成功フラッシュメッセージが表示される
     
    public function test_author_can_update_review_and_sees_success_message(): void
    {
        $author = User::factory()->create();
        $book = Book::factory()->create();
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
            'rating' => 3,
            'comment' => '更新前コメント',
        ]);

        $response = $this->actingAs($author)
            ->put(route('reviews.update', $review), [
                'rating' => 5,
                'comment' => '更新後コメント',
            ]);

        $response->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを更新しました');

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'rating' => 5,
            'comment' => '更新後コメント',
        ]);

        $this->actingAs($author)
            ->get(route('books.show', $book))
            ->assertSee('レビューを更新しました')
            ->assertSee('更新後コメント');
    }
    */

    /**
     * 投稿者本人がレビューを削除すると削除され、関連いいねも適切に処理される
    */
    public function test_author_can_delete_review_and_related_likes_are_handled(): void
    {
        $author = User::factory()->create();
        $liker = User::factory()->create();
        $book = Book::factory()->create();
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
        ]);

        $like = ReviewLike::factory()->create([
            'user_id' => $liker->id,
            'review_id' => $review->id,
        ]);

        $response = $this->actingAs($author)
            ->delete(route('reviews.destroy', $review));

        $response->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを削除しました');

        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('review_likes', [
            'id' => $like->id,
            'review_id' => $review->id,
        ]);
    }
}
