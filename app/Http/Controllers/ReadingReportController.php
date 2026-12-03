<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReadingReportController extends Controller
{
    /**
     * マイ読書レポート画面を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $reviews = Review::query()
            ->with(['book.genres'])
            ->where('user_id', $userId)
            ->get();

        $totalReviews = $reviews->count();
        $booksRead = $reviews->pluck('book_id')->filter()->unique()->count();
        $averageRating = $totalReviews > 0 ? (float) $reviews->avg('rating') : 0.0;

        // 評価分布（1〜5星ごとの件数を 0-indexed の Collection [星1, 星2, 星3, 星4, 星5] で保持）
        $ratingDistribution = $this->buildRatingDistribution($reviews);

        // 高評価書籍 TOP5（4星以上の書籍を評価の高い順に最大5件）
        $topRatedBooks = $this->buildTopRatedBooks($reviews);

        // ジャンル別評価傾向 TOP5（ジャンルごとの平均評価・件数を高い順に最大5件）
        $genreRatings = $this->buildGenreRatings($reviews);

        $stats = [
            'summary' => [
                'total_reviews' => $totalReviews,
                'books_read' => $booksRead,
                'average_rating' => $averageRating,
            ],
            'rating_distribution' => $ratingDistribution,
            'top_rated_books' => $topRatedBooks,
            'genre_ratings' => $genreRatings,
        ];

        return view('reports.index', compact('stats'));
    }

    /**
     * 1〜5星ごとのレビュー件数分布を作成する
     *
     * @param  Collection<int, Review>  $reviews
     * @return Collection<int, int>
     */
    private function buildRatingDistribution(Collection $reviews): Collection
    {
        $countsByRating = $reviews->groupBy('rating')->map->count();

        return collect(range(1, 5))->map(function (int $star) use ($countsByRating): int {
            return (int) ($countsByRating->get($star, 0));
        });
    }

    /**
     * 4星以上の書籍を評価の高い順に最大5件取得する
     *
     * @param  Collection<int, Review>  $reviews
     * @return Collection<int, array<string, mixed>>
     */
    private function buildTopRatedBooks(Collection $reviews): Collection
    {
        return $reviews
            ->filter(fn (Review $review): bool => (int) $review->rating >= 4 && $review->book !== null)
            ->sortByDesc(fn (Review $review): array => [
                (int) $review->rating,
                $review->created_at?->timestamp ?? 0,
                (int) $review->id,
            ])
            ->unique('book_id')
            ->take(5)
            ->values()
            ->map(function (Review $review): array {
                return [
                    'id' => $review->book->id,
                    'title' => $review->book->title,
                    'author' => $review->book->author,
                    'rating' => (int) $review->rating,
                ];
            });
    }

    /**
     * ジャンル別の平均評価とレビュー件数を高い順に最大5件取得する
     *
     * @param  Collection<int, Review>  $reviews
     * @return Collection<int, array<string, mixed>>
     */
    private function buildGenreRatings(Collection $reviews): Collection
    {
        $genreEntries = collect();

        foreach ($reviews as $review) {
            if ($review->book === null) {
                continue;
            }

            foreach ($review->book->genres as $genre) {
                $genreEntries->push([
                    'id' => $genre->id,
                    'name' => $genre->name,
                    'rating' => (int) $review->rating,
                ]);
            }
        }

        return $genreEntries
            ->groupBy('id')
            ->map(function (Collection $items): array {
                $first = $items->first();
                $count = $items->count();
                $avgRating = $count > 0 ? (float) $items->avg('rating') : 0.0;

                return [
                    'id' => $first['id'],
                    'name' => $first['name'],
                    'count' => $count,
                    'average_rating' => $avgRating,
                ];
            })
            ->sortByDesc(fn (array $genre): array => [
                $genre['average_rating'],
                $genre['count'],
            ])
            ->take(5)
            ->values();
    }
}
