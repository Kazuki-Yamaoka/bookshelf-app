<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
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
}
