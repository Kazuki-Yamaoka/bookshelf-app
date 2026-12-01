<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Book;
use App\Models\Review;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /**
     * レビュー編集画面を表示する
     *
     * @param  Review  $review
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function edit(Review $review): View
    {
        $this->authorize('update', $review);

        $review->load('book');

        return view('reviews.edit', compact('review'));
    }

    /**
     * レビューを新規投稿する
     *
     * @param  ReviewRequest  $request
     * @param  Book  $book
     * @return RedirectResponse
     */
    public function store(ReviewRequest $request, Book $book): RedirectResponse
    {
        $validated = $request->validated();

        try {
            DB::transaction(function () use ($request, $book, $validated): void {
                Review::query()->create([
                    'user_id' => $request->user()->id,
                    'book_id' => $book->id,
                    'rating' => (int) $validated['rating'],
                    'comment' => $validated['comment'],
                ]);
            });
        } catch (\Throwable) {
            return redirect()
                ->route('books.show', $book)
                ->withInput()
                ->with('error', 'レビューの投稿に失敗しました');
        }

        return redirect()
            ->route('books.show', $book)
            ->with('success', 'レビューを投稿しました');
    }

    /**
     * レビューを更新する
     *
     * @param  ReviewRequest  $request
     * @param  Review  $review
     * @return RedirectResponse
     */
    public function update(ReviewRequest $request, Review $review): RedirectResponse
    {
        $this->authorize('update', $review);

        $validated = $request->validated();

        try {
            DB::transaction(function () use ($review, $validated): void {
                $review->update([
                    'rating' => (int) $validated['rating'],
                    'comment' => $validated['comment'],
                ]);
            });
        } catch (\Throwable) {
            return redirect()
                ->route('reviews.edit', $review)
                ->withInput()
                ->with('error', 'レビューの更新に失敗しました');
        }

        return redirect()
            ->route('books.show', $review->book)
            ->with('success', 'レビューを更新しました');
    }

    /**
     * レビューを削除する
     *
     * @param  Review  $review
     * @return RedirectResponse
     */
    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);

        $book = $review->book;

        try {
            DB::transaction(function () use ($review): void {
                $review->likedByUsers()->detach();
                $review->delete();
            });
        } catch (\Throwable) {
            return redirect()
                ->route('books.show', $book)
                ->with('error', 'レビューの削除に失敗しました');
        }

        return redirect()
            ->route('books.show', $book)
            ->with('success', 'レビューを削除しました');
    }

    /**
     * レビューのいいね状態をトグルする
     *
     * @param  Request  $request
     * @param  Review  $review
     * @return RedirectResponse
     */
    public function like(Request $request, Review $review): RedirectResponse
    {
        $user = $request->user();
        $isLiked = $user->likedReviews()->where('reviews.id', $review->id)->exists();

        try {
            DB::transaction(function () use ($user, $review, $isLiked): void {
                if ($isLiked) {
                    $user->likedReviews()->detach($review->id);
                } else {
                    $user->likedReviews()->attach($review->id);
                }
            });
        } catch (\Throwable) {
            return redirect()->route('books.show', $review->book);
        }

        return redirect()->route('books.show', $review->book);
    }
}
