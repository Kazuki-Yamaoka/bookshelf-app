<?php

namespace App\Http\Requests;

use App\Enums\ReadingPlanStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReadingPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->user()?->id;

        // ※ 実際の ReadingPlanStatus のケース名・値に合わせて調整してください
        $blockingStatuses = [
            ReadingPlanStatus::InProgress->value,
            ReadingPlanStatus::Expired->value,
        ];

        return [
            'book_id' => [
                'required',
                'integer',
                Rule::exists('books', 'id'),
                Rule::unique('reading_plans', 'book_id')
                    ->where(function ($query) use ($userId, $blockingStatuses) {
                        return $query
                            ->where('user_id', $userId)
                            ->whereIn('status', $blockingStatuses);
                    }),
            ],
            'target_date' => ['required', 'date', 'after_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'book_id.required' => '書籍を選択してください。',
            'book_id.integer' => '書籍の指定が不正です。',
            'book_id.exists' => '選択された書籍が存在しません。',
            'book_id.unique' => '選択された書籍はすでに進行中または期限切れの読書計画に登録されています。',
            'target_date.required' => '期日を入力してください。',
            'target_date.date' => '期日は正しい日付形式で入力してください。',
            'target_date.after_or_equal' => '期日は本日以降の日付を入力してください。',
        ];
    }
}
