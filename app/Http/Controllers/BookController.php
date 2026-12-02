<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class BookController extends Controller
{
    /**
     * 書籍一覧画面を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    public function index(Request $request): View
    {
        $books = Book::query()
            ->with('genres')
            ->withAvg('reviews', 'rating')
            ->latest('id')
            ->paginate(10);

        return view('books.index', compact('books'));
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

            $book->genres()->sync($validated['genre_ids'] ?? []);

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

        $book->genres()->sync($validated['genre_ids'] ?? []);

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
