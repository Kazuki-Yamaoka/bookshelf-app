<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class BookSearchSortTest extends TestCase
{
    use RefreshDatabase;

    /**
     * キーワード検索でタイトルまたは著者に部分一致する書籍が表示される
     */
    public function test_keyword_search_filters_by_title_or_author(): void
    {
        $user = User::factory()->create();

        $titleMatch = Book::factory()->create([
            'title' => 'Laravel実践ガイド',
            'author' => '山田太郎',
        ]);
        $authorMatch = Book::factory()->create([
            'title' => 'PHP基礎入門',
            'author' => '鈴木花子（Laravel寄稿）',
        ]);
        $unmatched = Book::factory()->create([
            'title' => 'データベース設計',
            'author' => '佐藤次郎',
        ]);

        $response = $this->actingAs($user)
            ->get(route('books.index', ['keyword' => 'Laravel']));

        $response->assertOk()
            ->assertSee($titleMatch->title)
            ->assertSee($authorMatch->title)
            ->assertDontSee($unmatched->title);
    }

    /**
     * ジャンル絞り込みで選択ジャンルに紐づく書籍のみ表示される
     */
    public function test_genre_filter_shows_only_books_attached_to_selected_genre(): void
    {
        $user = User::factory()->create();
        $targetGenre = Genre::factory()->create(['name' => '技術書']);
        $otherGenre = Genre::factory()->create(['name' => '小説']);

        $targetBook = Book::factory()->create(['title' => '対象ジャンル本']);
        $targetBook->genres()->attach($targetGenre->id);

        $otherBook = Book::factory()->create(['title' => '別ジャンル本']);
        $otherBook->genres()->attach($otherGenre->id);

        $noGenreBook = Book::factory()->create(['title' => 'ジャンル未設定本']);

        $response = $this->actingAs($user)
            ->get(route('books.index', ['genre' => $targetGenre->id]));

        $response->assertOk()
            ->assertSee($targetBook->title)
            ->assertDontSee($otherBook->title)
            ->assertDontSee($noGenreBook->title);
    }

    /**
     * 並び順（latest / oldest / title）が機能する
     */
    public function test_sort_options_work_as_expected(): void
    {
        $user = User::factory()->create();

        $oldBook = Book::factory()->create([
            'title' => 'Bの本',
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);
        $midBook = Book::factory()->create([
            'title' => 'Aの本',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
        $newBook = Book::factory()->create([
            'title' => 'Cの本',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // latest / newest（新しい順）
        $latestResponse = $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'latest']));
        $latestResponse->assertOk()
            ->assertSeeInOrder([$newBook->title, $midBook->title, $oldBook->title]);

        // oldest（古い順）
        $oldestResponse = $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'oldest']));
        $oldestResponse->assertOk()
            ->assertSeeInOrder([$oldBook->title, $midBook->title, $newBook->title]);

        // title（タイトル昇順）
        $titleResponse = $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'title']));
        $titleResponse->assertOk()
            ->assertSeeInOrder([$midBook->title, $oldBook->title, $newBook->title]);
    }

    /**
     * 並び順（rating）が機能する
     */
    public function test_rating_sort_orders_higher_ratings_first_and_unreviewed_last(): void
    {
        $user = User::factory()->create();
        $reviewer1 = User::factory()->create();
        $reviewer2 = User::factory()->create();

        $lowRatedBook = Book::factory()->create(['title' => '低評価本']);
        Review::factory()->create([
            'book_id' => $lowRatedBook->id,
            'user_id' => $reviewer1->id,
            'rating' => 2,
        ]);

        $highRatedBook = Book::factory()->create(['title' => '高評価本']);
        Review::factory()->create([
            'book_id' => $highRatedBook->id,
            'user_id' => $reviewer2->id,
            'rating' => 5,
        ]);

        $unreviewedBook = Book::factory()->create(['title' => '未レビュー本']);

        $response = $this->actingAs($user)
            ->get(route('books.index', ['sort' => 'rating']));

        $response->assertOk()
            ->assertSeeInOrder([
                $highRatedBook->title,
                $lowRatedBook->title,
                $unreviewedBook->title,
            ]);
    }

    /**
     * 検索条件・絞り込み・並び順がページネーションに引き継がれる
     */
    public function test_search_filter_and_sort_are_preserved_across_pagination(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => 'プログラミング']);

        for ($i = 1; $i <= 12; $i++) {
            $book = Book::factory()->create([
                'title' => sprintf('検索対象本 %02d', $i),
                'author' => '共通著者',
                'created_at' => now()->subMinutes(20 - $i),
                'updated_at' => now()->subMinutes(20 - $i),
            ]);
            $book->genres()->attach($genre->id);
        }

        // 除外対象（別キーワード）
        Book::factory()->create([
            'title' => '対象外の本',
            'author' => '別著者',
        ]);

        $params = [
            'keyword' => '検索対象',
            'genre' => $genre->id,
            'sort' => 'oldest',
            'page' => 2,
        ];

        $response = $this->actingAs($user)
            ->get(route('books.index', $params));

        $response->assertOk()
            ->assertSee('検索対象本 11')
            ->assertSee('検索対象本 12')
            ->assertDontSee('対象外の本');
    }
}
