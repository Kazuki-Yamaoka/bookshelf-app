<?php

namespace Tests\Feature\Api\v1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sanctum認証およびBookPolicyによる認可のテストクラス
 */
class SanctumBookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sanctum未認証状態で書き込み系API（POST / PUT / DELETE）を実行した際、
     * すべて401 Unauthorizedが返却されるか確認するテスト
     */
    public function test_unauthenticated_write_requests_return_401(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $user->id,
            'isbn' => '9784873115658',
        ]);

        // 未認証での新規作成（POST）は401
        $this->postJson('/api/v1/books', [
            'user_id' => $user->id,
            'title' => '未認証書籍',
            'author' => '著者名',
            'isbn' => '9784101010014',
            'published_date' => '2020-01-01',
            'description' => '説明文',
            'image_url' => 'https://example.com/sample.jpg',
            'genres' => [$genre->id],
        ])->assertStatus(401);

        // 未認証での更新（PUT）は401
        $this->putJson("/api/v1/books/{$book->id}", [
            'user_id' => $user->id,
            'title' => '未認証更新',
            'author' => '著者名',
            'isbn' => $book->isbn,
            'published_date' => '2020-01-01',
            'description' => '説明文',
            'image_url' => 'https://example.com/sample.jpg',
            'genres' => [$genre->id],
        ])->assertStatus(401);

        // 未認証での削除（DELETE）は401
        $this->deleteJson("/api/v1/books/{$book->id}")
            ->assertStatus(401);
    }

    /**
     * Sanctum認証済みユーザーが自身の所有する書籍を更新（200）および削除（204）できるか確認するテスト
     */
    public function test_owner_can_update_and_delete_own_book(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '自分の書籍',
            'author' => '著者名',
            'isbn' => '9784101010014',
            'published_date' => '2020-01-01',
            'description' => '説明文',
            'image_url' => 'https://example.com/own.jpg',
        ]);
        $book->genres()->attach($genre->id);

        Sanctum::actingAs($owner, ['*']);

        // 自分の書籍の更新検証（200）
        $this->putJson("/api/v1/books/{$book->id}", [
            'user_id' => $owner->id,
            'title' => '本人が更新した書籍',
            'author' => $book->author,
            'isbn' => $book->isbn,
            'published_date' => '2021-05-01',
            'description' => '更新後の説明',
            'image_url' => 'https://example.com/own-updated.jpg',
            'genres' => [$genre->id],
        ])->assertStatus(200)
            ->assertJsonPath('data.title', '本人が更新した書籍');

        // 自分の書籍の削除検証（204）
        $this->deleteJson("/api/v1/books/{$book->id}")
            ->assertStatus(204);
    }

    /**
     * Sanctum認証済みユーザーが他ユーザー所有の書籍を更新・削除しようとした際、
     * Policyにより弾かれて403とエラーJSONが返却され、DBデータが変更・削除されないか確認するテスト
     */
    public function test_other_user_cannot_update_or_delete_book_and_receives_403(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '他人の書籍',
            'author' => '著者名',
            'isbn' => '9784101010014',
            'published_date' => '2020-01-01',
            'description' => '説明文',
            'image_url' => 'https://example.com/other.jpg',
        ]);
        $book->genres()->attach($genre->id);

        Sanctum::actingAs($otherUser, ['*']);

        // 他ユーザーによる更新試行は403
        $this->putJson("/api/v1/books/{$book->id}", [
            'user_id' => $owner->id,
            'title' => '不正更新試行',
            'author' => $book->author,
            'isbn' => $book->isbn,
            'published_date' => '2021-05-01',
            'description' => '不正更新',
            'image_url' => 'https://example.com/hack.jpg',
            'genres' => [$genre->id],
        ])->assertStatus(403)
            ->assertJson([
                'error' => 'この操作を実行する権限がありません。',
            ]);

        // 他ユーザーによる削除試行は403
        $this->deleteJson("/api/v1/books/{$book->id}")
            ->assertStatus(403)
            ->assertJson([
                'error' => 'この操作を実行する権限がありません。',
            ]);

        // 元の書籍レコードが残っていることの確認
        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '他人の書籍',
        ]);
    }

    /**
     * 正しい認証情報でログインした場合、Sanctumのアクセストークンが発行されるか確認
     */
    public function test_login_returns_sanctum_token_with_valid_credentials(): void
    {
        // Arrange: 検証用ユーザーを作成
        $password = 'secret-password';
        $user = User::factory()->create([
            'email' => 'api-user@example.com',
            'password' => bcrypt($password),
        ]);

        // Act: 正しいメールアドレスとパスワードでAPIログインリクエストを送信
        // ※ 実際のルートに合わせて '/api/v1/login' 等に変更してください
        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        // Assert: 200 OK とトークン構造が返り、DBにSanctumトークンが保存されることを確認
        $response->assertStatus(200)
            ->assertJsonStructure([
                'access_token',
                'token_type',
            ])
            ->assertJson([
                'token_type' => 'Bearer',
            ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $user->id,
            'name' => 'attendance-api-token',
        ]);
    }

    /**
     * パスワードが誤っている場合、401エラーが返りトークンが発行されないか確認
     */
    public function test_login_fails_with_invalid_password(): void
    {
        // Arrange: 検証用ユーザーを作成
        $user = User::factory()->create([
            'email' => 'api-user@example.com',
            'password' => bcrypt('correct-password'),
        ]);

        // Act: 誤ったパスワードでログインリクエストを送信
        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        // Assert: 401 Unauthorized とエラーメッセージが返り、トークンが作成されないことを確認
        $response->assertStatus(401)
            ->assertJson([
                'message' => 'メールアドレスまたはパスワードが正しくありません。',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * バリデーションエラー（未入力・不正なメール形式）の場合、422エラーが返るか確認
     */
    public function test_login_validation_fails_with_invalid_input(): void
    {
        // Arrange: 不正な入力データを用意
        $payload = [
            'email' => 'invalid-email',
            'password' => '',
        ];

        // Act: ログインエンドポイントへ送信
        $response = $this->postJson('/api/v1/login', $payload);

        // Assert: email と password のバリデーションエラー（422）が返ることを確認
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }
}
