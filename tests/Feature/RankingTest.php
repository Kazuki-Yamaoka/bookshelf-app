<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザー（ゲスト）でもランキング画面（公開ページ）にアクセスできる
     */
    public function test_guest_can_access_ranking_index(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create([
            'title' => '公開ランキング書籍',
            'user_id' => $user->id,
        ]);

        Review::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => 5,
        ]);

        $this->get(route('ranking.index'))
            ->assertOk()
            ->assertSee('公開ランキング書籍');
    }

    /**
     * ランキング画面でレビュー平均評価TOP10が降順表示され、レビューがない書籍は表示されない
     */
    public function test_ranking_displays_top_10_books_by_average_rating_desc_and_excludes_unreviewed_books(): void
    {
        $user = User::factory()->create();

        // レビューがない書籍（ランキングに表示されないこと）
        $unreviewedBook = Book::factory()->create([
            'title' => 'レビューなし書籍',
            'user_id' => $user->id,
        ]);

        // 11冊作成し、平均評価が降順になるようレビューを付与（上位10件のみ表示されること）
        $books = [];
        for ($i = 1; $i <= 11; $i++) {
            $books[$i] = Book::factory()->create([
                'title' => "ランキング対象書籍{$i}",
                'user_id' => $user->id,
            ]);
        }

        // 平均評価が上から順になるように設定（11番目は最も低くしてTOP10外にする）
        $ratingsByIndex = [
            1 => [5, 5],  // 平均 5.00
            2 => [5, 4],  // 平均 4.50
            3 => [4, 4],  // 平均 4.00
            4 => [4, 3],  // 平均 3.50
            5 => [3, 3],  // 平均 3.00
            6 => [3, 2],  // 平均 2.50
            7 => [2, 2],  // 平均 2.00
            8 => [2, 1],  // 平均 1.50
            9 => [1, 1],  // 平均 1.00
            10 => [1],    // 平均 1.00（レビュー1件・同点時はレビュー数が多い9番目が先）
            11 => [1],    // 平均 1.00（11番目なのでTOP10から除外）
        ];

        foreach ($ratingsByIndex as $index => $ratings) {
            foreach ($ratings as $rating) {
                Review::factory()->create([
                    'user_id' => $user->id,
                    'book_id' => $books[$index]->id,
                    'rating' => $rating,
                ]);
            }
        }

        $response = $this->actingAs($user)->get(route('ranking.index'));

        $response->assertOk()
            ->assertViewHas('rankedBooks', function ($rankedBooks) use ($books, $unreviewedBook) {
                if ($rankedBooks->count() !== 10) {
                    return false;
                }

                if ($rankedBooks->contains('id', $unreviewedBook->id)) {
                    return false;
                }

                if ($rankedBooks->contains('id', $books[11]->id)) {
                    return false;
                }

                $expectedIds = [
                    $books[1]->id,
                    $books[2]->id,
                    $books[3]->id,
                    $books[4]->id,
                    $books[5]->id,
                    $books[6]->id,
                    $books[7]->id,
                    $books[8]->id,
                    $books[9]->id,
                    $books[10]->id,
                ];

                return $rankedBooks->pluck('id')->all() === $expectedIds;
            })
            ->assertSee('ランキング対象書籍1')
            ->assertDontSee('レビューなし書籍');
    }
}
