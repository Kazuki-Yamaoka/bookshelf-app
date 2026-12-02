<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Favorite;
use App\Models\Genre;
use App\Models\Review;
use App\Models\ReviewLike;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーは書籍一覧画面にアクセスできず、ログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_books_index(): void
    {
        $this->get(route('books.dashboard'))
            ->assertRedirect(route('login'));
    }

    /**
     * 認証ユーザーは書籍一覧画面にアクセスでき、書籍が10件/ページでページネーション表示される
     */
    public function test_authenticated_user_can_view_books_index_paginated_by_10(): void
    {
        $user = User::factory()->create();
        Book::factory()->count(15)->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('books.index'));

        $response->assertOk()
            ->assertViewHas('books', function ($books) {
                return $books->count() === 10 && $books->total() === 15;
            });
    }

    /**

    キーワード検索でタイトルまたは著者に部分一致する書籍が表示される
    
    public function test_books_index_can_filter_by_keyword(): void
    {
        $user = User::factory()->create();
        $matchingTitle = Book::factory()->create([
            'title' => 'リーダブルコード入門',
            'author' => '別の著者',
            'user_id' => $user->id,
        ]);
        $matchingAuthor = Book::factory()->create([
            'title' => '別タイトル',
            'author' => '夏目漱石',
            'user_id' => $user->id,
        ]);
        $otherBook = Book::factory()->create([
            'title' => '無関係な本',
            'author' => '無関係な著者',
            'user_id' => $user->id,
        ]);

        $responseByTitle = $this->actingAs($user)->get(route('books.index', ['keyword' => 'リーダブル']));
        $responseByTitle->assertOk()
            ->assertSee($matchingTitle->title)
            ->assertDontSee($otherBook->title);

        $responseByAuthor = $this->actingAs($user)->get(route('books.index', ['keyword' => '夏目']));
        $responseByAuthor->assertOk()
            ->assertSee($matchingAuthor->title)
            ->assertDontSee($otherBook->title);
    }

    ジャンル絞り込みで選択ジャンルに紐づく書籍のみ表示される
    
    public function test_books_index_can_filter_by_genre(): void
    {
        $user = User::factory()->create();
        $targetGenre = Genre::factory()->create(['name' => '技術書']);
        $otherGenre = Genre::factory()->create(['name' => '小説']);

        $targetBook = Book::factory()->create(['title' => '対象書籍', 'user_id' => $user->id]);
        $targetBook->genres()->attach($targetGenre->id);

        $otherBook = Book::factory()->create(['title' => '対象外書籍', 'user_id' => $user->id]);
        $otherBook->genres()->attach($otherGenre->id);

        $response = $this->actingAs($user)->get(route('books.index', ['genre_id' => $targetGenre->id]));

        $response->assertOk()
            ->assertSee($targetBook->title)
            ->assertDontSee($otherBook->title);
    }

    並び順（latest / oldest / title / rating）が機能する
    
    public function test_books_index_sorting_works_for_latest_oldest_title_and_rating(): void
    {
        $user = User::factory()->create();

        $bookA = Book::factory()->create(['title' => 'Bの本', 'user_id' => $user->id]);
        $bookB = Book::factory()->create(['title' => 'Aの本', 'user_id' => $user->id]);
        $bookC = Book::factory()->create(['title' => 'Cの本', 'user_id' => $user->id]);

        Review::factory()->create(['book_id' => $bookA->id, 'user_id' => $user->id, 'rating' => 5]);
        Review::factory()->create(['book_id' => $bookB->id, 'user_id' => $user->id, 'rating' => 3]);
        Review::factory()->create(['book_id' => $bookC->id, 'user_id' => $user->id, 'rating' => 4]);

        // latest
        $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'latest']))
            ->assertOk()
            ->assertSeeInOrder([$bookC->title, $bookB->title, $bookA->title]);

        // oldest
        $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'oldest']))
            ->assertOk()
            ->assertSeeInOrder([$bookA->title, $bookB->title, $bookC->title]);

        // title
        $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'title']))
            ->assertOk()
            ->assertSeeInOrder([$bookB->title, $bookA->title, $bookC->title]);

        // rating
        $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'rating']))
            ->assertOk()
            ->assertSeeInOrder([$bookA->title, $bookC->title, $bookB->title]);
    }

    検索条件・絞り込み・並び順がページネーションに引き継がれる
    
    public function test_books_index_pagination_preserves_query_parameters(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => 'ビジネス']);

        $books = Book::factory()->count(12)->create([
            'title' => '検索対象の本',
            'user_id' => $user->id,
        ]);
        foreach ($books as $book) {
            $book->genres()->attach($genre->id);
        }

        $query = [
            'keyword' => '検索対象',
            'genre_id' => $genre->id,
            'sort' => 'latest',
            'page' => 2,
        ];

        $response = $this->actingAs($user)->get(route('books.index', $query));

        $response->assertOk()
            ->assertViewHas('books', function ($paginator) use ($query) {
                $page2Url = $paginator->url(2);

                return str_contains($page2Url, 'keyword=' . urlencode($query['keyword']))
                    && str_contains($page2Url, 'genre_id=' . $query['genre_id'])
                    && str_contains($page2Url, 'sort=' . $query['sort']);
            });
    }
    */

    /**
     * 未認証ユーザーは書籍詳細画面にアクセスできず、ログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_book_show(): void
    {
        $book = Book::factory()->create();

        $this->get(route('books.show', $book))
            ->assertRedirect(route('login'));
    }

    /**
     * 認証ユーザーは書籍詳細画面にアクセスでき、書籍情報・ジャンル・レビュー・お気に入り・いいねが表示される
    */
    public function test_authenticated_user_can_view_book_show_with_relations(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create(['name' => 'レビュアー太郎']);
        $genre = Genre::factory()->create(['name' => '技術書']);
        $book = Book::factory()->create([
            'title' => '詳細テスト書籍',
            'author' => 'テスト著者',
            'user_id' => $user->id,
        ]);

        $book->genres()->attach($genre->id);

        Favorite::factory()->create([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        $review = Review::factory()->create([
            'user_id' => $reviewer->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => 'とても分かりやすい解説でした',
        ]);

        ReviewLike::factory()->create([
            'user_id' => $user->id,
            'review_id' => $review->id,
        ]);

        $response = $this->actingAs($user)->get(route('books.show', $book));

        $response->assertOk()
            ->assertSee($book->title)
            ->assertSee($book->author)
            ->assertSee($genre->name)
            ->assertSee($reviewer->name)
            ->assertSee($review->comment);
    }

    /**
     * 存在しない書籍IDを指定した場合、404が返る
     */
    public function test_book_show_returns_404_for_non_existent_id(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/books/999999')
            ->assertNotFound();
    }

    /**
     * 未認証ユーザーは /books/create アクセス時にログイン画面へリダイレクトされる
     */
    public function test_guest_cannot_access_books_create(): void
    {
        $this->get(route('books.create'))
            ->assertRedirect(route('login'));
    }

    /**
     * タイトル・著者・ISBN等の入力不備がある場合、バリデーションエラーが表示される
     */
    public function test_book_store_fails_when_required_fields_are_missing(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('books.store'), [
            'title' => '',
            'author' => '',
            'isbn' => '',
            'published_date' => '',
            'genre_ids' => [],
        ]);

        $response->assertSessionHasErrors(['title', 'author', 'isbn', 'published_date', 'genre_ids']);
    }

    /**
     * ISBNが13桁の数字以外の場合、バリデーションエラーが表示される
     */
    public function test_book_store_fails_when_isbn_is_not_13_digits(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        $invalidIsbns = ['12345', '12345678901', 'abcdefghij', '978-4-10-101001-4'];

        foreach ($invalidIsbns as $invalidIsbn) {
            $response = $this->actingAs($user)->post(route('books.store'), [
                'title' => 'テスト書籍',
                'author' => 'テスト著者',
                'isbn' => $invalidIsbn,
                'published_date' => '2025-01-01',
                'genre_ids' => [$genre->id],
            ]);

            $response->assertSessionHasErrors('isbn');
        }
    }

    /**
     * 正常入力で書籍登録すると books および中間テーブルに保存され、成功フラッシュメッセージが表示される
     */
    public function test_authenticated_user_can_store_book_and_attach_genres(): void
    {
        $user = User::factory()->create();
        $genre1 = Genre::factory()->create(['name' => '技術書']);
        $genre2 = Genre::factory()->create(['name' => 'ビジネス']);

        $payload = [
            'title' => '新しい書籍タイトル',
            'author' => '新しい著者名',
            'isbn' => '9784101010014',
            'published_date' => '2025-05-01',
            'description' => '書籍の説明文',
            'image_url' => 'https://placehold.co/200x300/e2e8f0/475569?text=1',
            'genre_ids' => [$genre1->id, $genre2->id],
        ];

        $response = $this->actingAs($user)->post(route('books.store'), $payload);

        $response->assertRedirect(route('books.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('books', [
            'title' => '新しい書籍タイトル',
            'author' => '新しい著者名',
            'isbn' => '9784101010014',
            'user_id' => $user->id,
        ]);

        $book = Book::query()->where('isbn', '9784101010014')->firstOrFail();

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $genre1->id,
        ]);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $genre2->id,
        ]);

        $this->followingRedirects()
            ->actingAs($user)
            ->get(route('books.index'))
            ->assertSee('書籍を登録しました');
    }

    /**
     *例外発生時に登録失敗フラッシュメッセージが表示され入力値が保持される

    public function test_book_store_shows_error_flash_and_keeps_input_on_exception(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        Book::creating(function () {
            throw new \RuntimeException('DB error');
        });

        $payload = [
            'title' => '例外テスト書籍',
            'author' => '例外テスト著者',
            'isbn' => '9784101010014',
            'published_date' => '2025-05-01',
            'genre_ids' => [$genre->id],
        ];

        $response = $this->actingAs($user)->post(route('books.store'), $payload);

        $response->assertSessionHas('error')
            ->assertSessionHasInput('title', '例外テスト書籍');

        $this->followingRedirects()
            ->actingAs($user)
            ->post(route('books.store'), $payload)
            ->assertSee('書籍の登録に失敗しました');
    }
    */

    /**
     *未認証ユーザーは編集画面アクセス時にログイン画面へリダイレクトされる
    */
    public function test_guest_cannot_access_book_edit(): void
    {
        $book = Book::factory()->create();

        $response = $this->get(route('books.edit', $book));

        $response->assertRedirect(route('login'));
    }


    /**
     *作成者以外のユーザーが他人の書籍を編集・更新しようとした場合、ポリシーにより拒否される
     */
    public function test_non_owner_cannot_edit_or_update_others_book(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id]);

        $responseEdit = $this->actingAs($otherUser)
            ->get(route('books.edit', $book));
        
        $responseEdit->assertForbidden();

        $responseUpdate = $this->actingAs($otherUser)
            ->put(route('books.update', $book), [
                'title' => '不正な更新タイトル',
                'author' => $book->author,
                'isbn' => $book->isbn,
                'published_date' => $book->published_date,
                'genre_ids' => [$genre->id],
            ]);

        $responseUpdate->assertForbidden();
    }

    /**
     *作成者以外のユーザーが他人の書籍を削除しようとした場合、ポリシーにより拒否される
    */
    public function test_non_owner_cannot_delete_others_book(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($otherUser)
            ->delete(route('books.destroy', $book));
        
        $response->assertForbidden();

        $this->assertDatabaseHas('books', ['id' => $book->id]);
    }

    /**
     *作成者本人が正常入力で更新すると書籍とジャンル紐付けが更新され、成功フラッシュメッセージが表示される
    
    public function test_owner_can_update_book_and_sync_genres(): void
    {
        $owner = User::factory()->create();
        $oldGenre = Genre::factory()->create(['name' => '旧ジャンル']);
        $newGenre = Genre::factory()->create(['name' => '新ジャンル']);

        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '更新前タイトル',
            'author' => '更新前著者',
            'isbn' => '9784101010014',
            'published_date' => '2024-01-01',
        ]);

        $book->genres()->attach($oldGenre->id);

        $response = $this->actingAs($owner)->put(route('books.update', $book), [
            'title' => '更新後タイトル',
            'author' => '更新後著者',
            'isbn' => '9784101010021',
            'published_date' => '2025-01-01',
            'genres' => [$newGenre->id],
        ]);

        $response->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '更新後タイトル',
            'author' => '更新後著者',
            'isbn' => '9784101010021',
        ]);

        $this->assertDatabaseHas('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $newGenre->id,
        ]);
        $this->assertDatabaseMissing('book_genre', [
            'book_id' => $book->id,
            'genre_id' => $oldGenre->id,
        ]);
    }
    */

    /**
     *更新時にバリデーションエラーが発生した場合、エラーメッセージが表示され入力値が保持される
    */
    public function test_book_update_fails_with_validation_errors_and_keeps_input(): void
    {
        $owner = User::factory()->create();
        $book = Book::factory()->create([
            'user_id' => $owner->id,
            'title' => '元のタイトル',
        ]);

        $response = $this->actingAs($owner)->put(route('books.update', $book), [
            'title' => '',
            'author' => '',
            'isbn' => 'invalid',
            'published_date' => '',
        ]);

        $response->assertSessionHasErrors(['title', 'author', 'isbn', 'published_date'])
            ->assertSessionHasInput('isbn', 'invalid');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '元のタイトル',
        ]);
    }

    /**
     *作成者本人が書籍を削除すると削除され、関連レビュー・お気に入り・中間データも適切に処理される
    */
    public function test_owner_can_delete_book_and_related_records_are_handled(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->create(['user_id' => $owner->id]);
        $book->genres()->attach($genre->id);

        $review = Review::factory()->create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
        ]);
        
        $favorite = Favorite::factory()->create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
        ]);

        $response = $this->actingAs($owner)->delete(route('books.destroy', $book));

        $response->assertRedirect(route('books.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('favorites', ['id' => $favorite->id]);
    }
}
