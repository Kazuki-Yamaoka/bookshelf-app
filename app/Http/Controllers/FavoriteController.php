<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    /**
     * ログインユーザーのお気に入り書籍一覧を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function index(Request $request): View
    {
        $books = $request->user()
            ->favoriteBooks()
            ->with('genres')
            ->withAvg('reviews', 'rating')
            ->latest('favorites.created_at')
            ->paginate(10);

        return view('favorites.index', compact('books'));
    }

    /**
     * 書籍のお気に入り登録・解除を切り替える
     *
     * @param  Request  $request
     * @param  Book  $book
     * @return RedirectResponse
     */
    public function toggle(Request $request, Book $book): RedirectResponse
    {
        $user = $request->user();
        $isFavorited = $user->favoriteBooks()->where('books.id', $book->id)->exists();

        try {
            DB::transaction(function () use ($user, $book, $isFavorited): void {
                if ($isFavorited) {
                    $user->favoriteBooks()->detach($book->id);
                } else {
                    $user->favoriteBooks()->attach($book->id);
                }
            });
        } catch (\Throwable) {
            $errorMessage = $isFavorited
                ? 'お気に入りの解除に失敗しました'
                : 'お気に入りの追加に失敗しました';

            return redirect()
                ->route('books.show', $book)
                ->with('error', $errorMessage);
        }

        return redirect()->route('books.show', $book);
    }
}
