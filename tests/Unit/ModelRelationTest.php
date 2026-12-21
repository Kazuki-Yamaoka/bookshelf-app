<?php

namespace Tests\Unit;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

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

    /**
     * 書籍モデルの published_date が日付型（Carbonインスタンス）にキャストされるかを確認するテスト
     */
    public function test_book_published_date_cast(): void
    {
        // 文字列の日付を渡して Book インスタンスを生成
        $book = new Book([
            'published_date' => '2026-12-18',
        ]);

        // Carbonインスタンスに変換され、期待する日付フォーマットで取得できることを検証
        $this->assertInstanceOf(Carbon::class, $book->published_date);
        $this->assertSame('2026-12-18', $book->published_date->format('Y-m-d'));
    }

    /**
     * 読書計画モデルの target_date・completed_at・status がそれぞれの型やEnumにキャストされるかを確認するテスト
     */
    public function test_reading_plan_casts(): void
    {
        // 日付・日時文字列とステータス値を渡して ReadingPlan インスタンスを生成
        $plan = new ReadingPlan([
            'target_date' => '2026-12-18',
            'completed_at' => '2026-12-12 10:30:00',
            'status' => 'in_progress',
        ]);

        // target_date が Carbon に変換されていることを検証
        $this->assertInstanceOf(Carbon::class, $plan->target_date);
        $this->assertSame('2026-12-18', $plan->target_date->format('Y-m-d'));

        // completed_at が Carbon に変換されていることを検証
        $this->assertInstanceOf(Carbon::class, $plan->completed_at);
        $this->assertSame('2026-12-12 10:30:00', $plan->completed_at->format('Y-m-d H:i:s'));

        // status が ReadingPlanStatus Enum に変換されていることを検証
        $this->assertInstanceOf(ReadingPlanStatus::class, $plan->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
    }

    /**
     * レビューモデルの rating が整数型（int）にキャストされるかを確認するテスト
     */
    public function test_review_rating_cast(): void
    {
        // 文字列の数値 '5' を渡して Review インスタンスを生成
        $review = new Review([
            'rating' => '5',
        ]);

        // 文字列ではなく整数型（int）として扱われることを検証
        $this->assertIsInt($review->rating);
        $this->assertSame(5, $review->rating);
    }

    /**
     * ユーザーモデルの email_verified_at が日時型（Carbon）に、password がハッシュ化されて扱われるかを確認するテスト
     */
    public function test_user_casts(): void
    {
        // 検証日時と平文パスワードを渡して User インスタンスを生成
        $user = new User([
            'email_verified_at' => '2026-12-12 09:00:00',
            'password' => 'secret-password',
        ]);

        // email_verified_at が Carbon に変換されていることを検証
        $this->assertInstanceOf(Carbon::class, $user->email_verified_at);
        $this->assertSame('2026-12-12 09:00:00', $user->email_verified_at->format('Y-m-d H:i:s'));

        // password がハッシュ化されており、元のパスワードと照合できることを検証
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }
}
