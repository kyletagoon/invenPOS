<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $categoryId = $this->route('category') ? $this->route('category')->id : null;

        return [
            'category_name' => [
                'required',
                'string',
                'max:100',
                // Ensure the name is unique across categories
                Rule::unique('categories', 'category_name')->ignore($categoryId),
            ],
            // ADD THIS LINE:
            'parent_id' => ['nullable', 'exists:categories,id'],
        ];
    }
}