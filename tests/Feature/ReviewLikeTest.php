<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\Reviewlike;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewLikeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 認証ユーザーがいいねトグルを実行すると状態が切り替わる（メッセージなし）
     */
    public function test_authenticated_user_can_toggle_review_like_without_flash_message(): void
    {
        $user = User::factory()->create();
        $author = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $author->id]);
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
        ]);

        // いいね追加（トグル1回目）
        $addResponse = $this->actingAs($user)
            ->post(route('reviews.like', $review));

        $addResponse->assertRedirect(route('books.show', $book))
            ->assertSessionMissing('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseHas('review_likes', [
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);

        // いいね解除（トグル2回目）
        $removeResponse = $this->actingAs($user)
            ->post(route('reviews.like', $review));

        $removeResponse->assertRedirect(route('books.show', $book))
            ->assertSessionMissing('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('review_likes', [
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);
    }

    /**
     * ReviewLikeモデルから関連するUserおよびReviewモデルを取得できるか確認
     */
    public function test_review_like_belongs_to_user_and_review(): void
    {
        // Arrange: ユーザー、投稿者、書籍、レビュー、いいねレコードを作成
        $user = User::factory()->create();
        $author = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $author->id]);
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
        ]);
        $like = Reviewlike::create([
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);

        // Act: リレーション経由で親モデルを取得
        $relatedUser = $like->user;
        $relatedReview = $like->review;

        // Assert: 期待するUserとReviewに紐づいていることを確認
        $this->assertInstanceOf(User::class, $relatedUser);
        $this->assertSame($user->id, $relatedUser->id);

        $this->assertInstanceOf(Review::class, $relatedReview);
        $this->assertSame($review->id, $relatedReview->id);
    }

    /**
     * ReviewLikeモデルのfillable属性（user_id, review_id）による一括代入が機能するか確認
     */
    public function test_review_like_fillable_attributes(): void
    {
        // Arrange: ユーザー、投稿者、書籍、レビューを作成
        $user = User::factory()->create();
        $author = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $author->id]);
        $review = Review::factory()->create([
            'user_id' => $author->id,
            'book_id' => $book->id,
        ]);

        // Act: create() でfillable項目を一括代入して保存
        $like = Reviewlike::create([
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);

        // Assert: DBに期待通りの値が保存されていることを確認
        $this->assertDatabaseHas('review_likes', [
            'id' => $like->id,
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);
    }
}
