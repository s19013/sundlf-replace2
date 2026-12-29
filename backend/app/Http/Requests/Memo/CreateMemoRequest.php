<?php

namespace App\Http\Requests\Memo;

use Illuminate\Foundation\Http\FormRequest;

class CreateMemoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'stars' => ['nullable', 'integer', 'min:0', 'max:5'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['integer'],
        ];
    }
}
