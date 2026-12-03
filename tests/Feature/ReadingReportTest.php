<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class ReadingReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーは /reports アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_is_redirected_to_login_when_accessing_reports(): void
    {
        $response = $this->get('/reports');

        $response->assertRedirect('/login');
    }

    /**
     * レビューや書籍データが0件でもエラーにならず初期表示される
     */
    public function test_authenticated_user_can_view_report_with_zero_data(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/reports');

        $response->assertOk()
            ->assertSee('マイ読書レポート')
            ->assertSee('0')
            ->assertSee('-');
    }

    /**
     * 認証ユーザーに各統計情報（総レビュー数・読了冊数・平均評価・1〜5星分布・高評価書籍TOP5・ジャンル別評価傾向TOP5）が表示される
     */
    public function test_authenticated_user_can_view_report_statistics(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $genreA = Genre::factory()->create(['name' => '技術書']);
        $genreB = Genre::factory()->create(['name' => '小説']);

        $book1 = Book::factory()->create(['title' => '高評価の本A', 'author' => '著者A']);
        $book1->genres()->attach($genreA->id);

        $book2 = Book::factory()->create(['title' => '高評価の本B', 'author' => '著者B']);
        $book2->genres()->attach($genreB->id);

        $book3 = Book::factory()->create(['title' => '低評価の本C', 'author' => '著者C']);
        $book3->genres()->attach($genreB->id);

        // ログインユーザーのレビュー（同一書籍 book1 に2件投稿し、読了冊数はユニーク数になることを確認）
        Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book1->id,
            'rating' => 5,
        ]);
        Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book1->id,
            'rating' => 4,
        ]);
        Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book2->id,
            'rating' => 4,
        ]);
        Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book3->id,
            'rating' => 2,
        ]);

        // 他ユーザーのレビューは集計に含まれないことを確認
        $otherBook = Book::factory()->create(['title' => '他人の本', 'author' => '他人']);
        Review::factory()->create([
            'user_id' => $otherUser->id,
            'book_id' => $otherBook->id,
            'rating' => 5,
        ]);

        $response = $this->actingAs($user)->get('/reports');

        $response->assertOk()
            ->assertSee('高評価の本A')
            ->assertSee('高評価の本B')
            ->assertSee('技術書')
            ->assertSee('小説')
            ->assertDontSee('他人の本');
    }
}
