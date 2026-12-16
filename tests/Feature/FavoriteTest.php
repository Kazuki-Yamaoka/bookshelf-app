<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Favorite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoriteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 認証ユーザーがお気に入りトグルを実行すると状態が切り替わる（メッセージなし）
     */
    public function test_authenticated_user_can_toggle_favorite_without_flash_message(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);

        // 追加（トグル1回目）
        $addResponse = $this->actingAs($user)
            ->post(route('favorites.toggle', $book));

        $addResponse->assertRedirect(route('books.show', $book))
            ->assertSessionMissing('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseHas('favorites', [
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        // 解除（トグル2回目）
        $removeResponse = $this->actingAs($user)
            ->post(route('favorites.toggle', $book));

        $removeResponse->assertRedirect(route('books.show', $book))
            ->assertSessionMissing('success')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('favorites', [
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);
    }

    /**
     * 未認証ユーザーは /favorites アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_favorites_index(): void
    {
        $Response = $this->get(route('favorites.index'));

        $Response->assertRedirect(route('login'));
    }

    /**
     * 認証ユーザーのお気に入り書籍が10件/ページでページネーション表示される
     */
    public function test_authenticated_user_sees_favorite_books_paginated_by_10(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(15)->create(['user_id' => $user->id]);
        $user->favoriteBooks()->attach($books->pluck('id'));

        $response = $this->actingAs($user)->get(route('favorites.index'));

        $response->assertOk()
            ->assertViewHas('books', function ($paginator) {
                return $paginator->count() === 10 && $paginator->total() === 15;
            });
    }

    /**
     * 他ユーザーのお気に入り書籍が一覧に混ざらない
     */
    public function test_favorites_index_does_not_include_other_users_favorites(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $myFavoriteBook = Book::factory()->create([
            'title' => '自分のお気に入り書籍',
            'user_id' => $user->id,
        ]);
        $otherFavoriteBook = Book::factory()->create([
            'title' => '他ユーザーのみのお気に入り書籍',
            'user_id' => $otherUser->id,
        ]);

        $user->favoriteBooks()->attach($myFavoriteBook->id);
        $otherUser->favoriteBooks()->attach($otherFavoriteBook->id);

        $response = $this->actingAs($user)->get(route('favorites.index'));

        $response->assertOk()
            ->assertSee($myFavoriteBook->title)
            ->assertDontSee($otherFavoriteBook->title);
    }

    /**
     * Favoriteモデルから関連するUserおよびBookモデルを取得できるか確認
     */
    public function test_favorite_belongs_to_user_and_book(): void
    {
        // Arrange: ユーザー、書籍、お気に入りレコードを作成
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $favorite = Favorite::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        // Act: リレーション経由で親モデルを取得
        $relatedUser = $favorite->user;
        $relatedBook = $favorite->book;

        // Assert: 期待するUserとBookに紐づいていることを確認
        $this->assertInstanceOf(User::class, $relatedUser);
        $this->assertSame($user->id, $relatedUser->id);

        $this->assertInstanceOf(Book::class, $relatedBook);
        $this->assertSame($book->id, $relatedBook->id);
    }

    /**
     * Favoriteモデルのfillable属性（user_id, book_id）による一括代入が機能するか確認
     */
    public function test_favorite_fillable_attributes(): void
    {
        // Arrange: 紐づけるユーザーと書籍を作成
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);

        // Act: create() でfillable項目を一括代入して保存
        $favorite = Favorite::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        // Assert: DBに期待通りの値が保存されていることを確認
        $this->assertDatabaseHas('favorites', [
            'id' => $favorite->id,
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);
    }
}
