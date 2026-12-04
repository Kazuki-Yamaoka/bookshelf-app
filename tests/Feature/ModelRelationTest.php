<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

/**
 * 各モデルのEloquentリレーション（多対多・1対多・逆参照）を検証するテスト
 */
class ModelRelationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 書籍とジャンルの多対多リレーション（$book->genres / $genre->books）が正しく機能するか確認
     */
    public function test_book_and_genre_many_to_many_relation(): void
    {
        $book = Book::factory()->create();
        $genreA = Genre::factory()->create();
        $genreB = Genre::factory()->create();

        $book->genres()->attach([$genreA->id, $genreB->id]);

        $this->assertCount(2, $book->fresh()->genres);
        $this->assertTrue($genreA->fresh()->books->contains($book));
    }

    /**
     * ユーザー・書籍・レビュー・読書計画の各リレーションが双方向に取得できるか確認
     */
    public function test_user_reviews_and_reading_plans_relations(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $review = Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => 'とても面白かった',
        ]);

        $plan = ReadingPlan::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        $this->assertTrue($user->reviews->contains($review));
        $this->assertTrue($book->reviews->contains($review));
        $this->assertSame($user->id, $review->user->id);
        $this->assertSame($book->id, $review->book->id);

        $this->assertTrue($user->readingPlans->contains($plan));
        $this->assertSame($user->id, $plan->user->id);
        $this->assertSame($book->id, $plan->book->id);
    }
}