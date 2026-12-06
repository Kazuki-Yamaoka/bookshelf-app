<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\v1\IndexBookRequest;
use App\Http\Requests\Api\v1\StoreBookRequest;
use App\Http\Requests\Api\v1\UpdateBookRequest;
use App\Http\Resources\IndexBookResource;
use App\Http\Resources\ShowBookResource;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    /**
     * 書籍一覧を取得する
     *
     * @param  IndexBookRequest  $request  バリデーション済み検索リクエスト
     * @return AnonymousResourceCollection 書籍一覧のJSONリソースコレクション
     */
    public function index(IndexBookRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        // 1. クエリビルダーの初期化（ジャンル・登録者・レビュー集計を付与）
        $query = Book::query()
            ->with(['genres', 'user'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when(! empty($filters['keyword']), function ($q) use ($filters) {
                $keyword = $filters['keyword'];
                $q->where(function ($subQuery) use ($keyword) {
                    $subQuery->where('title', 'like', "%{$keyword}%")
                        ->orWhere('author', 'like', "%{$keyword}%");
                });
            })
            ->when(! empty($filters['genre_id']), function ($q) use ($filters) {
                $genreId = (int) $filters['genre_id'];
                $q->whereHas('genres', function ($subQuery) use ($genreId) {
                    $subQuery->where('genres.id', $genreId);
                });
            });

        // 2. ソート順の適用
        match ($filters['sort'] ?? 'latest') {
            'oldest' => $query->orderBy('id', 'asc'),
            'title' => $query->orderBy('title', 'asc'),
            'rating' => $query->orderByDesc('reviews_avg_rating')->orderBy('id', 'desc'),
            default => $query->orderBy('id', 'desc'),
        };

        // 3. ページネーションの件数取得
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        // 4. ページネーション実行
        $books = $query->paginate($perPage);

        // 5. リソースコレクションに包んで返却
        return IndexBookResource::collection($books);
    }

    /**
     * 書籍詳細を取得する
     *
     * @param  Book  $book  対象書籍モデル
     * @return ShowBookResource 書籍詳細のJSONリソース
     */
    public function show(Book $book): ShowBookResource
    {
        $book->load(['genres', 'user', 'reviews.user'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        return new ShowBookResource($book);
    }

    /**
     * 書籍を新規登録する
     *
     * @param  StoreBookRequest  $request  バリデーション済み登録リクエスト
     * @return JsonResponse 作成された書籍のJSONレスポンス（201）
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->validated();

        $book = DB::transaction(function () use ($data, $request) {
            $created = Book::query()->create([
                'user_id' => $data['user_id'] ?? $request->user()?->id,
                'title' => $data['title'],
                'author' => $data['author'],
                'isbn' => $data['isbn'],
                'published_date' => $data['published_date'],
                'description' => $data['description'] ?? null,
                'image_url' => $data['image_url'] ?? null,
            ]);

            $created->genres()->sync($data['genres']);

            return $created->load(['genres', 'user', 'reviews.user'])
                ->loadAvg('reviews', 'rating')
                ->loadCount('reviews');
        });

        return (new ShowBookResource($book))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 書籍を更新する
     *
     * @param  UpdateBookRequest  $request  バリデーション済み更新リクエスト
     * @param  Book  $book  対象書籍モデル
     * @return JsonResponse 更新された書籍のJSONレスポンス（200）
     */
    public function update(UpdateBookRequest $request, Book $book): JsonResponse
    {
        $this->authorize('update', $book);

        $data = $request->validated();

        DB::transaction(function () use ($book, $data) {
            $book->update([
                'user_id' => $data['user_id'] ?? $book->user_id,
                'title' => $data['title'],
                'author' => $data['author'],
                'isbn' => $data['isbn'],
                'published_date' => $data['published_date'],
                'description' => $data['description'] ?? null,
                'image_url' => $data['image_url'] ?? null,
            ]);

            $book->genres()->sync($data['genres']);
        });

        $book->load(['genres', 'user', 'reviews.user'])
            ->loadAvg('reviews', 'rating')
            ->loadCount('reviews');

        return (new ShowBookResource($book))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * 書籍を削除する
     *
     * @param  Book  $book  対象書籍モデル
     * @return JsonResponse 削除完了レスポンス（204）
     */
    public function destroy(Book $book): JsonResponse
    {
        $this->authorize('delete', $book);

        DB::transaction(function () use ($book) {
            $book->genres()->detach();
            $book->delete();
        });

        return response()->json(null, 204);
    }
}