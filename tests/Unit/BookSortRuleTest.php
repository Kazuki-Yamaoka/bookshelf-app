<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BookSortRuleTest extends TestCase
{
    /**
     * ソート指定を許可された値に正規化し、不正値や未指定は 'latest' に戻す
     */
    private function normalizeSort(?string $sort): string
    {
        return match ($sort) {
            'latest', 'oldest', 'title', 'rating' => $sort,
            default => 'latest',
        };
    }

    /**
     * 平均評価の高い順に並べ替え、評価なし（null）は末尾に配置する
     */
    private function sortByRatingDescNullLast(array $books): array
    {
        usort($books, function (array $a, array $b): int {
            $ratingA = $a['avg_rating'];
            $ratingB = $b['avg_rating'];

            if ($ratingA === null && $ratingB === null) {
                return 0;
            }
            if ($ratingA === null) {
                return 1; // レビューなしは後ろ
            }
            if ($ratingB === null) {
                return -1;
            }

            return $ratingB <=> $ratingA;
        });

        return $books;
    }

    /**
     * null や未知のソートキーが 'latest' にフォールバックし、有効なキーはそのまま返るか確認
     */
    public function test_normalize_sort_falls_back_to_latest_for_unknown_values(): void
    {
        $this->assertSame('latest', $this->normalizeSort(null));
        $this->assertSame('latest', $this->normalizeSort('unknown'));
        $this->assertSame('rating', $this->normalizeSort('rating'));
    }

    /**
     * 平均評価の降順になり、レビューなし（null）の書籍が一番後ろに回るか確認
     */
    public function test_sort_by_rating_places_unrated_books_last(): void
    {
        $books = [
            ['title' => 'レビューなし本', 'avg_rating' => null],
            ['title' => '評価4.2の本', 'avg_rating' => 4.2],
            ['title' => '評価4.8の本', 'avg_rating' => 4.8],
        ];

        $sorted = $this->sortByRatingDescNullLast($books);

        $this->assertSame(['評価4.8の本', '評価4.2の本', 'レビューなし本'], array_column($sorted, 'title'));
    }
}
