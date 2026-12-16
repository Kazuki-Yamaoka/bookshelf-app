<?php

namespace App\Http\Controllers;

use App\Enums\ReadingPlanStatus;
use App\Http\Requests\StoreReadingPlanRequest;
use App\Http\Requests\UpdateReadingPlanRequest;
use App\Models\Book;
use App\Models\ReadingPlan;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ReadingPlanController extends Controller
{
    /**
     * 読書計画一覧画面を表示する
     *
     *
     * @throws BindingResolutionException
     */
    public function index(Request $request): View
    {
        $userId = $request->user()->id;
        $statusInput = $request->query('status');

        $validStatus = is_string($statusInput)
            ? ReadingPlanStatus::tryFrom($statusInput)
            : null;

        $currentStatus = $validStatus?->value;

        $readingPlans = ReadingPlan::query()
            ->with('book')
            ->where('user_id', $userId)
            ->when($validStatus !== null, function ($query) use ($validStatus): void {
                $query->where('status', $validStatus->value);
            })
            ->orderBy('target_date')
            ->orderByDesc('id')
            ->get();

        return view('reading-plans.index', compact('readingPlans', 'currentStatus'));
    }

    /**
     * 読書計画を完了（読了）状態に更新する
     */
    public function complete(Request $request, ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('complete', $plan);

        DB::beginTransaction();

        try {
            $plan->update([
                'status' => ReadingPlanStatus::Completed,
                'completed_at' => now(),
            ]);

            DB::commit();

            return redirect()
                ->route('reading-plans.index')
                ->with('success', '読書計画を完了にしました。');
        } catch (Throwable $e) {
            DB::rollBack();

            return redirect()
                ->route('reading-plans.index')
                ->with('error', '読書計画の完了処理に失敗しました。');
        }
    }

    /**
     * 読書計画作成画面を表示する
     *
     *
     * @throws BindingResolutionException
     */
    public function create(Request $request): View
    {
        $books = Book::query()
            ->orderBy('title')
            ->get();

        return view('reading-plans.create', compact('books'));
    }

    /**
     * 読書計画を新規登録する
     *
     * @param  ReadingPlanRequest  $request
     */
    public function store(StoreReadingPlanRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::beginTransaction();

        try {
            ReadingPlan::query()->create([
                'user_id' => $request->user()->id,
                'book_id' => $validated['book_id'],
                'target_date' => $validated['target_date'],
                'status' => $validated['status'] ?? ReadingPlanStatus::InProgress,
            ]);

            DB::commit();

            return redirect()
                ->route('reading-plans.index')
                ->with('success', '読書計画を作成しました。');
        } catch (Throwable $e) {
            DB::rollBack();

            return redirect()
                ->route('reading-plans.create')
                ->withInput()
                ->with('error', '読書計画の作成に失敗しました。');
        }
    }

    /**
     * 読書計画編集画面を表示する
     *
     *
     * @throws BindingResolutionException
     */
    public function edit(Request $request, ReadingPlan $plan): View
    {
        $this->authorize('update', $plan);

        $plan->load('book');

        return view('reading-plans.edit', [
            'readingPlan' => $plan,
        ]);
    }

    /**
     * 読書計画を更新する
     */
    public function update(UpdateReadingPlanRequest $request, ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('update', $plan);

        // UIで編集ボタンを非表示にしていても、直接リクエストされた場合に備えて完了済みは更新不可にする
        if ($plan->status === ReadingPlanStatus::Completed) {
            return redirect()
                ->route('reading-plans.index')
                ->with('error', '完了済みの読書計画は更新できません。');
        }

        $validated = $request->validated();
        $newTargetDate = $validated['target_date'];

        $attributes = [
            'target_date' => $newTargetDate,
        ];

        // 期限切れの計画を今日以降の日付に更新する場合は「進行中」へ戻す
        if (
            $plan->status === ReadingPlanStatus::Expired
            && CarbonImmutable::parse($newTargetDate)->startOfDay()->gte(CarbonImmutable::today())
        ) {
            $attributes['status'] = ReadingPlanStatus::InProgress->value;
        }

        DB::beginTransaction();

        try {
            $plan->update($attributes);

            DB::commit();

            return redirect()
                ->route('reading-plans.index')
                ->with('success', '読書計画を更新しました。');
        } catch (Throwable $e) {
            DB::rollBack();

            return redirect()
                ->route('reading-plans.edit', $plan)
                ->withInput()
                ->with('error', '読書計画の更新に失敗しました。');
        }
    }

    /**
     * 読書計画を削除する
     */
    public function destroy(Request $request, ReadingPlan $plan): RedirectResponse
    {
        $this->authorize('delete', $plan);

        DB::beginTransaction();

        try {
            $plan->delete();

            DB::commit();

            return redirect()
                ->route('reading-plans.index')
                ->with('success', '読書計画を削除しました。');
        } catch (Throwable $e) {
            DB::rollBack();

            return redirect()
                ->route('reading-plans.index')
                ->with('error', '読書計画の削除に失敗しました。');
        }
    }
}
