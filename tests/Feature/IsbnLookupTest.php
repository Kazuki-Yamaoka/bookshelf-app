<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IsbnLookupTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 書籍登録時のISBN検索（13桁ISBN）で正常取得
     */
    public function test_valid_13_digit_isbn_returns_book_information(): void
    {
        $user = User::factory()->create();
        $isbn = '9784101010014';

        Http::fake([
            'https://www.googleapis.com/books/v1/volumes*' => Http::response([
                'items' => [
                    [
                        'volumeInfo' => [
                            'title' => 'テスト書籍タイトル',
                            'authors' => ['著者A', '著者B'],
                            'description' => '書籍の説明文です',
                            'publishedDate' => '2024-05-01',
                            'imageLinks' => [
                                'thumbnail' => 'http://books.google.com/books/content?id=test&printsec=frontcover&img=1&zoom=1',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->getJson("/books/isbn/{$isbn}");

        $response->assertOk()
            ->assertJson([
                'title' => 'テスト書籍タイトル',
                'author' => '著者A, 著者B',
                'description' => '書籍の説明文です',
                'published_date' => '2024-05-01',
                'image_url' => 'https://books.google.com/books/content?id=test&printsec=frontcover&img=1&zoom=1',
            ]);
    }

    /**
     * 不正入力時の挙動が確認できる（13桁未満・数字以外）
     */
    public function test_invalid_isbn_returns_validation_error(): void
    {
        $user = User::factory()->create();

        // 13桁未満（例：10桁）
        $shortResponse = $this->actingAs($user)
            ->getJson('/books/isbn/4101010014');

        $shortResponse->assertStatus(422)
            ->assertJsonStructure(['error']);

        // 数字以外を含むケース
        $nonNumericResponse = $this->actingAs($user)
            ->getJson('/books/isbn/978410101001a');

        $nonNumericResponse->assertStatus(422)
            ->assertJsonStructure(['error']);
    }

    /**
     * 書籍登録時のISBN検索（13桁ISBN）で該当書籍なし・404エラーが確認できる
     */
    public function test_isbn_not_found_returns_404(): void
    {
        $user = User::factory()->create();
        $isbn = '9780000000000';

        Http::fake([
            'https://www.googleapis.com/books/v1/volumes*' => Http::response([
                'items' => [],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->getJson("/books/isbn/{$isbn}");

        $response->assertStatus(404)
            ->assertJsonStructure(['error']);
    }

    /**
     * 書籍登録時のISBN検索（13桁ISBN）で外部APIエラー・502エラーが確認できる
     */
    public function test_external_api_failure_returns_502(): void
    {
        $user = User::factory()->create();
        $isbn = '9784101010014';

        Http::fake([
            'https://www.googleapis.com/books/v1/volumes*' => Http::response([], 500),
        ]);

        $response = $this->actingAs($user)
            ->getJson("/books/isbn/{$isbn}");

        $response->assertStatus(502)
            ->assertJsonStructure(['error']);
    }
}
