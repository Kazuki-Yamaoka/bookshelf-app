<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Http\Requests\UpdateGenreRequest;
use App\Models\Genre;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GenreController extends Controller
{
    /**
     * ジャンル一覧画面を表示する
     *
     * @param  Request  $request
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function index(Request $request): View
    {
        $genres = Genre::query()
            ->withCount('books')
            ->orderBy('name')
            ->get();

        return view('genres.index', compact('genres'));
    }

    /**
     * ジャンル登録画面を表示する
     *
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function create(): View
    {
        return view('genres.create');
    }

    /**
     * ジャンルを新規登録する
     *
     * @param  StoreGenreRequest  $request
     * @return RedirectResponse
     */
    public function store(StoreGenreRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            DB::transaction(function () use ($validated): void {
                Genre::query()->create([
                    'name' => $validated['name'],
                ]);
            });
        } catch (\Throwable) {
            return redirect()
                ->route('genres.create')
                ->withInput()
                ->with('error', 'ジャンルの登録に失敗しました');
        }

        return redirect()
            ->route('genres.index')
            ->with('success', 'ジャンルを登録しました');
    }

    /**
     * ジャンル詳細画面（指定ジャンルの書籍一覧）を表示する
     *
     * @param  Genre  $genre
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function show(Genre $genre): View
    {
        $books = $genre->books()
            ->with('genres')
            ->latest('books.id')
            ->paginate(10);

        return view('genres.show', compact('genre', 'books'));
    }

    /**
     * ジャンル編集画面を表示する
     *
     * @param  Genre  $genre
     * @return View
     *
     * @throws BindingResolutionException
     */
    public function edit(Genre $genre): View
    {
        return view('genres.edit', compact('genre'));
    }

    /**
     * ジャンル情報を更新する
     *
     * @param  UpdateGenreRequest  $request
     * @param  Genre  $genre
     * @return RedirectResponse
     */
    public function update(UpdateGenreRequest $request, Genre $genre): RedirectResponse
    {
        $validated = $request->validated();

        try {
            DB::transaction(function () use ($genre, $validated): void {
                $genre->update([
                    'name' => $validated['name'],
                ]);
            });
        } catch (\Throwable) {
            return redirect()
                ->route('genres.edit', $genre)
                ->withInput()
                ->with('error', 'ジャンルの更新に失敗しました');
        }

        return redirect()
            ->route('genres.index')
            ->with('success', 'ジャンルを更新しました');
    }

    /**
     * ジャンルを削除する
     *
     * @param  Genre  $genre
     * @return RedirectResponse
     */
    public function destroy(Genre $genre): RedirectResponse
    {
        $hasBooks = $genre->books()->exists();

        if ($hasBooks) {
            return redirect()
                ->route('genres.index')
                ->with('error', '紐づく書籍があるため削除できません');
        }

        try {
            DB::transaction(function () use ($genre): void {
                $genre->delete();
            });
        } catch (\Throwable) {
            return redirect()
                ->route('genres.index')
                ->with('error', 'ジャンルの削除に失敗しました');
        }

        return redirect()
            ->route('genres.index')
            ->with('success', 'ジャンルを削除しました');
    }
}
