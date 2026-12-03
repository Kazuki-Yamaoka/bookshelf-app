<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexBookRequest;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BookController extends Controller
{
    /**
     * 書籍一覧画面を表示する
     *
     * @param  IndexBookRequest  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function index(IndexBookRequest $request): View
    {
        $validated = $request->validated();

        $books = $this->buildFilteredBooksQuery($validated)
            ->paginate(10)
            ->withQueryString();

        $genres = Genre::query()
            ->orderBy('id')
            ->get();

        return view('books.index', compact('books', 'genres'));
    }

    /**
     * 検索・ソート条件を適用した書籍クエリを構築する
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Book>
     */
    private function buildFilteredBooksQuery(array $filters): Builder
    {
        $query = Book::query()
            ->with('genres')
            ->withAvg('reviews', 'rating');

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $escaped = addcslashes($keyword, '%_\\');
            $query->where(function (Builder $subQuery) use ($escaped): void {
                $subQuery->where('title', 'like', "%{$escaped}%")
                    ->orWhere('author', 'like', "%{$escaped}%");
            });
        }

        if (! empty($filters['genre'])) {
            $genreId = (int) $filters['genre'];
            $query->whereHas('genres', function (Builder $subQuery) use ($genreId): void {
                $subQuery->where('genres.id', $genreId);
            });
        }

        $sort = $filters['sort'] ?? 'latest';

        match ($sort) {
            'oldest' => $query->oldest('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'rating' => $query->orderByRaw('reviews_avg_rating IS NULL ASC')
                ->orderByDesc('reviews_avg_rating')
                ->orderByDesc('id'),
            default => $query->latest('id'),
        };

        return $query;
    }

    /**
     * 書籍一覧をCSVで出力する（仮実装：GET想定）
     *
     * @param  IndexBookRequest  $request
     * @return StreamedResponse
     */
    public function csv(IndexBookRequest $request): StreamedResponse
    {
        $validated = $request->validated();
        $books = $this->buildFilteredBooksQuery($validated)->get();

        $fileName = 'books_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($books): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            // Excel文字化け対策のUTF-8 BOM
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['ID', 'タイトル', '著者', 'ジャンル', '平均評価']);

            foreach ($books as $book) {
                $genreNames = $book->genres->pluck('name')->implode(' / ');
                $avgRating = $book->reviews_avg_rating !== null
                    ? number_format((float) $book->reviews_avg_rating, 1)
                    : '';

                fputcsv($handle, [
                    $book->id,
                    $book->title,
                    $book->author,
                    $genreNames,
                    $avgRating,
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * 書籍登録画面を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function create(Request $request): View
    {
        $genres = Genre::query()->orderBy('name')->get();

        return view('books.create', compact('genres'));
    }

    /**
     * 書籍を新規登録する
     *
     * @param  StoreBookRequest  $request
     * @return RedirectResponse
     */
    public function store(StoreBookRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::beginTransaction();

        try {
            $book = Book::query()->create([
                'title' => $validated['title'],
                'author' => $validated['author'],
                'isbn' => $validated['isbn'],
                'published_date' => $validated['published_date'],
                'description' => $validated['description'] ?? null,
                'image_url' => $validated['image_url'] ?? null,
                'user_id' => $request->user()?->id,
            ]);

            $book->genres()->sync($validated['genres'] ?? []);

            DB::commit();

            return redirect()
                ->route('books.index')
                ->with('success', '書籍を登録しました');
        } catch (Throwable $e) {
            DB::rollBack();

            return back()
                ->withInput()
                ->with('error', '書籍の登録に失敗しました');
        }
    }

    /**
     * 13桁ISBNからGoogle Books API経由で書籍情報を取得する
     *
     * @param  string  $isbn
     * @return JsonResponse
     */
    public function isbn(string $isbn): JsonResponse
    {
        $normalizedIsbn = preg_replace('/[^0-9]/', '', $isbn) ?? '';

        if (! preg_match('/^\d{13}$/', $normalizedIsbn)) {
            return response()->json([
                'error' => 'ISBNは13桁の数字で入力してください',
            ], 422);
        }

        try {
            $response = Http::timeout(5)
                ->acceptJson()
                ->get('https://www.googleapis.com/books/v1/volumes', [
                    'q' => 'isbn:' . $normalizedIsbn,
                ]);
        } catch (Throwable $e) {
            return response()->json([
                'error' => '外部APIとの通信に失敗しました',
            ], 502);
        }

        if ($response->failed()) {
            return response()->json([
                'error' => '書籍情報の取得に失敗しました',
            ], 502);
        }

        $firstItem = $response->json('items.0.volumeInfo');

        if (! is_array($firstItem)) {
            return response()->json([
                'error' => '該当する書籍が見つかりませんでした',
            ], 404);
        }

        $authors = $firstItem['authors'] ?? [];
        $author = is_array($authors) ? implode(', ', $authors) : '';

        $imageLinks = $firstItem['imageLinks'] ?? [];
        $imageUrl = $imageLinks['thumbnail'] ?? $imageLinks['smallThumbnail'] ?? null;
        if (is_string($imageUrl) && str_starts_with($imageUrl, 'http://')) {
            $imageUrl = 'https://' . substr($imageUrl, 7);
        }

        return response()->json([
            'title' => $firstItem['title'] ?? '',
            'author' => $author,
            'description' => $firstItem['description'] ?? '',
            'image_url' => $imageUrl,
            'published_date' => $firstItem['publishedDate'] ?? null,
        ]);
    }

    /**
     * 書籍詳細画面を表示する
     *
     * @param  Book  $book
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function show(Book $book): View
    {
        $book->load([
            'genres',
            'reviews' => fn ($query) => $query
                ->with('user')
                ->withCount('likedByUsers')
                ->latest(),
        ]);

        return view('books.show', compact('book'));
    }

    /**
     * 書籍編集画面を表示する
     *
     * @param  Book  $book
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function edit(Book $book): View
    {
        $this->authorize('edit', $book);

        $book->load('genres');
        $genres = Genre::query()->orderBy('name')->get();

        return view('books.edit', compact('book', 'genres'));
    }

    /**
     * 書籍情報を更新する
     *
     * @param  UpdateBookRequest  $request
     * @param  Book  $book
     * @return RedirectResponse
     */
    public function update(UpdateBookRequest $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        $validated = $request->validated();

        $book->update([
            'title' => $validated['title'],
            'author' => $validated['author'],
            'isbn' => $validated['isbn'],
            'published_date' => $validated['published_date'],
            'description' => $validated['description'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
        ]);

        $book->genres()->sync($validated['genres'] ?? []);

        return redirect()
            ->route('books.show', $book)
            ->with('success', '書籍を更新しました');
    }

    /**
     * 書籍を削除する
     *
     * @param  Book  $book
     * @return RedirectResponse
     *
     * @throws \Throwable
     */
    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);

        $book->delete();

        return redirect()
            ->route('books.index')
            ->with('success', '書籍を削除しました');
    }
}
