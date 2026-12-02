<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RankingController extends Controller
{
    /**
     * レビュー平均評価が高い書籍のランキング（TOP 10）を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function index(Request $request): View
    {
        $rankedBooks = Book::query()
            ->has('reviews')
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->orderByDesc('reviews_avg_rating')
            ->orderByDesc('reviews_count')
            ->orderBy('id')
            ->limit(10)
            ->get();

        return view('ranking.index', compact('rankedBooks'));
    }
}
