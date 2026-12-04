<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReadingReportCalculatorTest extends TestCase
{
    /**
     * レビュー配列からサマリー・評価分布・高評価書籍TOP5を算出する想定のロジック例
     */
    private function summarizeReviews(array $reviews): array
    {
        $totalCount = count($reviews);

        if ($totalCount === 0) {
            return [
                'total_reviews' => 0,
                'unique_books' => 0,
                'average_rating' => 0.0,
                'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
                'top_books' => [],
            ];
        }

        $bookIds = [];
        $sumRating = 0;
        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $highRatedBooks = [];

        foreach ($reviews as $review) {
            $rating = (int) $review['rating'];
            $bookId = (int) $review['book_id'];
            $title = (string) $review['book_title'];

            $bookIds[$bookId] = true;
            $sumRating += $rating;

            if (isset($distribution[$rating])) {
                $distribution[$rating]++;
            }

            if ($rating >= 4) {
                $highRatedBooks[] = [
                    'book_id' => $bookId,
                    'title' => $title,
                    'rating' => $rating,
                ];
            }
        }

        usort($highRatedBooks, fn ($a, $b) => $b['rating'] <=> $a['rating']);

        return [
            'total_reviews' => $totalCount,
            'unique_books' => count($bookIds),
            'average_rating' => round($sumRating / $totalCount, 1),
            'distribution' => $distribution,
            'top_books' => array_slice($highRatedBooks, 0, 5),
        ];
    }

    /**
     * 複数レビュー（同一書籍の重複レビュー含む）から総数・ユニーク冊数・平均点・星分布・TOP5が正しく計算されるか確認
     */
    public function test_summarize_reviews_calculates_stats_distribution_and_top5(): void
    {
        $reviews = [
            ['book_id' => 1, 'book_title' => '本A', 'rating' => 5],
            ['book_id' => 1, 'book_title' => '本A', 'rating' => 4], // 同一書籍の2件目
            ['book_id' => 2, 'book_title' => '本B', 'rating' => 3],
            ['book_id' => 3, 'book_title' => '本C', 'rating' => 5],
        ];

        $result = $this->summarizeReviews($reviews);

        $this->assertSame(4, $result['total_reviews']);
        $this->assertSame(3, $result['unique_books']);
        $this->assertSame(4.3, $result['average_rating']);
        $this->assertSame([1 => 0, 2 => 0, 3 => 1, 4 => 1, 5 => 2], $result['distribution']);
        $this->assertCount(3, $result['top_books']);
        $this->assertSame(5, $result['top_books'][0]['rating']);
    }

    /**
     * レビューが0件のときにゼロ埋め・空配列の初期値が返るか確認
     */
    public function test_summarize_reviews_handles_empty_reviews(): void
    {
        $result = $this->summarizeReviews([]);

        $this->assertSame(0, $result['total_reviews']);
        $this->assertSame(0, $result['unique_books']);
        $this->assertSame(0.0, $result['average_rating']);
        $this->assertSame([], $result['top_books']);
    }
}
