<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'author' => ['required', 'string', 'max:50'],
            'isbn' => [
                'required',
                'string',
                'regex:/^[0-9]{13}$/',
                Rule::unique('books', 'isbn')->ignore($this->route('book')),
            ],
            'published_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'max:255'],
            'genre_ids' => ['required', 'array', 'min:1'],
            'genre_ids.*' => ['integer', 'exists:genres,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => '未入力：タイトルを入力してください',
            'title.max' => '文字数超過：タイトルは120文字以内で入力してください',

            'author.required' => '著者が未入力の場合：著者を入力してください',
            'author.max' => '文字数超過：著者は50文字以内で入力してください',

            'isbn.required' => '未入力：ISBNを入力してください',
            'isbn.regex' => '桁数・形式不正：ISBNは13桁の数字で入力してください',
            'isbn.unique' => '重複：このISBNはすでに登録されています',

            'published_date.required' => '未入力：出版日を入力してください',
            'published_date.date' => '日付形式不正：出版日は正しい日付形式で入力してください',

            'description.max' => '文字数超過：説明は255文字以内で入力してください',

            'image_url.url' => 'URL形式不正：画像URLは正しいURL形式で入力してください',
            'image_url.max' => '文字数超過：画像URLは255文字以内で入力してください',

            'genre_ids.required' => '未選択：ジャンルを1つ以上選択してください',

            'genre_ids.*.exists' => '存在しないID：選択されたジャンルが不正です',
        ];
    }
}
