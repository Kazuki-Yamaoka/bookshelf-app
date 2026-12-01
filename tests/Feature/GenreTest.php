<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class GenreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーはジャンル一覧画面にアクセスできず、ログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_genres_index(): void
    {
        $response = $this->get(route('genres.index'));
        
        $response->assertRedirect(route('login'));
    }

    /**
     * ジャンル一覧画面が表示され、各ジャンルの書籍数が表示される
     */
    public function test_authenticated_user_can_view_genres_index_with_books_count(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '技術書']);
        $books = Book::factory()->count(3)->create(['user_id' => $user->id]);
        $genre->books()->attach($books->pluck('id'));

        $response = $this->actingAs($user)->get(route('genres.index'));

        $response->assertOk()
            ->assertSee('技術書')
            ->assertSee('3冊');
    }

    /**
     * 紐づく書籍がないジャンルの書籍数が0件と表示される
     */
    public function test_genre_without_books_shows_zero_books_count(): void
    {
        $user = User::factory()->create();
        Genre::factory()->create(['name' => 'エッセイ']);

        $response = $this->actingAs($user)->get(route('genres.index'));

        $response->assertOk()
            ->assertSee('エッセイ')
            ->assertSee('0冊');
    }

    /**
     * 未認証ユーザーはジャンル詳細画面にアクセスできず、ログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_genre_show(): void
    {
        $genre = Genre::factory()->create();

        $response = $this->get(route('genres.show', $genre));

        $response->assertRedirect(route('login'));
    }

    /**
     * ジャンル詳細画面で選択ジャンルに紐づく書籍が10件/ページで表示される
     */
    public function test_genre_show_displays_related_books_paginated_by_10(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '小説']);
        $otherGenre = Genre::factory()->create(['name' => 'SF']);

        $relatedBooks = Book::factory()->count(12)->create(['user_id' => $user->id]);
        $genre->books()->attach($relatedBooks->pluck('id'));

        $unrelatedBook = Book::factory()->create([
            'title' => '別ジャンルの本',
            'user_id' => $user->id,
        ]);

        $unrelatedBook->genres()->attach($otherGenre->id);

        $response = $this->actingAs($user)->get(route('genres.show', $genre));

        $response->assertOk()
            ->assertSee('小説')
            ->assertDontSee('別ジャンルの本')
            ->assertViewHas('books', function ($paginator) {
                return $paginator->count() === 10 && $paginator->total() === 12;
            });
    }

    /**
     * 存在しないジャンルIDを指定した場合、404が返る
     */
    public function test_genre_show_returns_404_for_non_existent_id(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get('/genres/999999');

        $response->assertNotFound();
    }

    /**
     * 未認証ユーザーはジャンル登録時にログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_genres_create_or_store(): void
    {
        $response = $this->get(route('genres.create'));
        
        $response->assertRedirect(route('login'));

        $responseStore = $this->post(route('genres.store'), ['name' => '新ジャンル']);
        
        $responseStore->assertRedirect(route('login'));
    }

    /**
     * ジャンル名未入力または重複時にバリデーションエラーが表示される
     */
    public function test_genre_store_fails_when_name_is_missing_or_duplicate(): void
    {
        $user = User::factory()->create();
        Genre::factory()->create(['name' => '既存ジャンル']);

        // 未入力
        $responseEmpty = $this->actingAs($user)
            ->post(route('genres.store'), ['name' => '']);

        $responseEmpty->assertSessionHasErrors('name');

        // 重複
        $response = $this->actingAs($user)
            ->post(route('genres.store'), ['name' => '既存ジャンル']);
        
        $response->assertSessionHasErrors('name');
    }

    /**
     * 正常入力でジャンルが登録され、成功フラッシュメッセージが表示される
     */
    public function test_authenticated_user_can_store_genre_and_sees_success_message(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('genres.store'), ['name' => '歴史']);

        $response->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを登録しました');

        $this->assertDatabaseHas('genres', ['name' => '歴史']);

        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertSee('ジャンルを登録しました')
            ->assertSee('歴史');
    }

    /**
     * 正常入力でジャンル名が更新され、成功フラッシュメッセージが表示される
     */
    public function test_authenticated_user_can_update_genre_and_sees_success_message(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '更新前ジャンル']);

        $response = $this->actingAs($user)
            ->put(route('genres.update', $genre), ['name' => '更新後ジャンル']);

        $response->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを更新しました');

        $this->assertDatabaseHas('genres', [
            'id' => $genre->id,
            'name' => '更新後ジャンル',
        ]);

        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertSee('ジャンルを更新しました')
            ->assertSee('更新後ジャンル');
    }

    /**
     * 自ジャンル名維持は許可され、他ジャンルと重複する名前への変更は拒否される
     */
    public function test_genre_update_allows_keeping_own_name_and_rejects_duplicate_name(): void
    {
        $user = User::factory()->create();
        $targetGenre = Genre::factory()->create(['name' => '対象ジャンル']);
        Genre::factory()->create(['name' => '重複先ジャンル']);

        // 自分自身のジャンル名を維持
        $responseSame = $this->actingAs($user)
            ->put(route('genres.update', $targetGenre), ['name' => '対象ジャンル']);

        $responseSame->assertRedirect(route('genres.index'))
            ->assertSessionHasNoErrors();

        // 他ジャンルと重複する名前へ変更
        $response = $this->actingAs($user)
            ->put(route('genres.update', $targetGenre), ['name' => '重複先ジャンル']);

        $response->assertSessionHasErrors('name');
    }

    /**
     * 紐づく書籍が存在するジャンルを削除しようとした場合、削除されず紐づく書籍がある旨のエラーが表示される
     */
    public function test_cannot_delete_genre_when_books_are_attached(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '削除不可ジャンル']);
        $book = Book::factory()->create(['user_id' => $user->id]);
        $genre->books()->attach($book->id);

        $response = $this->actingAs($user)
            ->delete(route('genres.destroy', $genre));

        $response->assertRedirect(route('genres.index'))
            ->assertSessionHas('error', '紐づく書籍があるため削除できません');

        $this->assertDatabaseHas('genres', ['id' => $genre->id]);

        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertSee('紐づく書籍があるため削除できません');
    }

    /**
     * 紐づく書籍が存在しないジャンルは削除され、成功フラッシュメッセージが表示される
     */
    public function test_can_delete_genre_when_no_books_are_attached(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '削除可能ジャンル']);

        $response = $this->actingAs($user)
            ->delete(route('genres.destroy', $genre));

        $response->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを削除しました');

        $this->assertDatabaseMissing('genres', ['id' => $genre->id]);

        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertSee('ジャンルを削除しました')
            ->assertDontSee('削除可能ジャンル');
    }
}
