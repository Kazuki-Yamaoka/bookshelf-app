<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexBookRequest extends FormRequest
{
    /**
     * リクエストの認可を行う
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * バリデーションルールを定義する
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'keyword' => ['nullable', 'string', 'max:255'],
            'genre' => ['nullable', 'integer', Rule::exists('genres', 'id')],
            'sort' => ['nullable', 'string', Rule::in(['newest', 'latest', 'oldest', 'rating', 'title'])],
        ];
    }

    /**
     * バリデーションエラーメッセージを定義する
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'keyword.string' => 'キーワードは文字列で入力してください',
            'keyword.max' => 'キーワードは255文字以内で入力してください',
            'genre.integer' => 'ジャンルの指定が不正です',
            'genre.exists' => '指定されたジャンルは存在しません',
            'sort.string' => '並び順の指定が不正です',
            'sort.in' => '指定された並び順は利用できません',
        ];
    }
}
