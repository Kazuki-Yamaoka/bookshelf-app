<?php

namespace Tests\Feature\Api\v1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * 書籍API（読み取り系・書き込み系）のテストクラス
 */
class BookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * GET /api/v1/books で書籍一覧が200で返却され、
     * per_pageによるページネーション、keyword検索、genre_id絞り込み、レビュー平均・件数が機能するか確認するテスト
     */
    public function test_index_returns_paginated_books_with_search_and_genre_filter(): void
    {
        $user = User::factory()->create(['name' => '山田太郎']);
        $novelGenre = Genre::factory()->create(['name' => '小説']);
        $techGenre = Genre::factory()->create(['name' => '技術書']);

        // 検索・評価集計確認用の書籍1（小説・レビュー平均3・件数2）
        $book1 = Book::factory()->create([
            'user_id' => $user->id,
            'title' => '吾輩は猫である',
            'author' => '夏目漱石',
            'isbn' => '9784101010014',
            'published_date' => '1905-01-01',
            'description' => '猫の視点から描いた小説',
            'image_url' => 'https://example.com/book1.jpg',
        ]);
        $book1->genres()->attach($novelGenre->id);

        Review::factory()->create(['user_id' => $user->id, 'book_id' => $book1->id, 'rating' => 4]);
        Review::factory()->create(['user_id' => $user->id, 'book_id' => $book1->id, 'rating' => 2]);

        // ジャンル絞り込み確認用の書籍2（技術書）
        $book2 = Book::factory()->create([
            'user_id' => $user->id,
            'title' => 'リーダブルコード',
            'author' => 'Dustin Boswell',
            'isbn' => '9784873115658',
            'published_date' => '2012-06-23',
            'description' => '読みやすいコードを書くための解説書',
            'image_url' => 'https://example.com/book2.jpg',
        ]);
        $book2->genres()->attach($techGenre->id);

        // 一覧・ページネーション（1件取得）の検証
        $response = $this->getJson('/api/v1/books?per_page=1&page=1');
        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure([
                'data' => [
                    [
                        'id',
                        'genre_id',
                        'genre_name',
                        'title',
                        'author',
                        'isbn',
                        'published_date',
                        'description',
                        'image_url',
                        'user_id',
                        'user_name',
                        'reviews_avg_rating',
                        'reviews_count',
                    ],
                ],
                'links',
                'meta',
            ]);

        // キーワード検索（title 部分一致）および平均評価・件数の検証
        $searchResponse = $this->getJson('/api/v1/books?keyword=猫');
        $searchResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', '吾輩は猫である')
            ->assertJsonPath('data.0.reviews_avg_rating', 3)
            ->assertJsonPath('data.0.reviews_count', 2);

        // ジャンルID絞り込みの検証
        $genreResponse = $this->getJson("/api/v1/books?genre_id={$techGenre->id}");
        $genreResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'リーダブルコード');
    }

    /**
     * GET /api/v1/books/{id} で該当書籍の詳細（ジャンル・レビュー含む）が200で返却され、
     * 存在しないIDを指定した場合は404とエラーJSONが返却されるか確認するテスト
     */
    public function test_show_returns_book_detail_and_404_when_not_found(): void
    {
        $owner = User::factory()->create(['name' => '山田太郎']);
        $reviewer = User::factory()->create(['name' => '佐藤次郎']);
        $genre = Genre::factory()->create(['name' => '小説']);

        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '坊っちゃん',
            'author' => '夏目漱石',
            'isbn' => '9784101010021',
            'published_date' => '1906-04-01',
            'description' => '痛快な青春小説',
            'image_url' => 'https://example.com/botchan.jpg',
        ]);
        $book->genres()->attach($genre->id);

        Review::factory()->create([
            'user_id' => $reviewer->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => '面白かったです',
        ]);

        // 存在するIDの取得検証（200）
        $response = $this->getJson("/api/v1/books/{$book->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.title', '坊っちゃん')
            ->assertJsonPath('data.genres.0.name', '小説')
            ->assertJsonPath('data.reviews.0.comment', '面白かったです');

        // 存在しないIDの取得検証（404）
        $notFoundResponse = $this->getJson('/api/v1/books/999999');
        $notFoundResponse->assertStatus(404)
            ->assertJson([
                'error' => '書籍情報が見つかりませんでした。',
            ]);
    }

    /**
     * POST /api/v1/books でバリデーションエラー時は422と日本語メッセージが返却され、
     * バリデーションを満たす正常データ送信時はレコードが作成されて201が返却されるか確認するテスト
     */
    public function test_store_creates_book_with_201_and_returns_422_on_validation_error(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        Sanctum::actingAs($user, ['*']);

        // 空データ送信時のバリデーションエラー検証（422）
        $invalidResponse = $this->postJson('/api/v1/books', []);
        $invalidResponse->assertStatus(422)
            ->assertJsonPath('errors.title.0', 'タイトルを入力してください。')
            ->assertJsonPath('errors.author.0', '著者を入力してください。')
            ->assertJsonPath('errors.isbn.0', 'ISBNを入力してください。');

        // バリデーションルールを満たす正常リクエストデータ
        $validPayload = [
            'user_id' => $user->id,
            'title' => '火花',
            'author' => '又吉直樹',
            'isbn' => '9784163902302',
            'published_date' => '2015-03-11',
            'description' => '芥川賞受賞作',
            'image_url' => 'https://example.com/hibana.jpg',
            'genres' => [$genre->id],
        ];

        // 正常作成の検証（201・DB保存確認）
        $createResponse = $this->postJson('/api/v1/books', $validPayload);
        $createResponse->assertStatus(201)
            ->assertJsonPath('data.title', '火花')
            ->assertJsonPath('data.isbn', '9784163902302');

        $this->assertDatabaseHas('books', [
            'user_id' => $user->id,
            'title' => '火花',
            'author' => '又吉直樹',
            'isbn' => '9784163902302',
        ]);
    }

    /**
     * PUT /api/v1/books/{id} と DELETE /api/v1/books/{id} で正常更新（200）・正常削除（204）され、
     * 存在しないIDを指定した場合はどちらも404が返却されるか確認するテスト
     */
    public function test_update_and_delete_book_and_return_404_when_not_found(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $user->id,
            'title' => '更新前タイトル',
            'author' => '更新前著者',
            'isbn' => '9784873115658',
            'published_date' => '2012-06-23',
            'description' => '更新前の説明',
            'image_url' => 'https://example.com/before.jpg',
        ]);
        $book->genres()->attach($genre->id);

        Sanctum::actingAs($user, ['*']);

        // バリデーションを満たす更新用リクエストデータ
        $updatePayload = [
            'user_id' => $user->id,
            'title' => '更新後タイトル',
            'author' => '更新後著者',
            'isbn' => $book->isbn,
            'published_date' => '2020-01-01',
            'description' => '更新後の説明',
            'image_url' => 'https://example.com/updated.jpg',
            'genres' => [$genre->id],
        ];

        // 既存書籍の更新検証（200）
        $updateResponse = $this->putJson("/api/v1/books/{$book->id}", $updatePayload);
        $updateResponse->assertStatus(200)
            ->assertJsonPath('data.title', '更新後タイトル');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '更新後タイトル',
            'author' => '更新後著者',
        ]);

        // 存在しないIDの更新検証（404）
        $this->putJson('/api/v1/books/999999', [
            'user_id' => $user->id,
            'title' => '存在しない書籍',
            'author' => '著者名',
            'isbn' => '9784101010014',
            'published_date' => '2020-01-01',
            'description' => '説明文',
            'image_url' => 'https://example.com/not-found.jpg',
            'genres' => [$genre->id],
        ])->assertStatus(404);

        // 既存書籍の削除検証（204）
        $deleteResponse = $this->deleteJson("/api/v1/books/{$book->id}");
        $deleteResponse->assertStatus(204);

        $this->assertDatabaseMissing('books', [
            'id' => $book->id,
        ]);

        // 存在しないIDの削除検証（404）
        $this->deleteJson('/api/v1/books/999999')
            ->assertStatus(404);
    }
}
