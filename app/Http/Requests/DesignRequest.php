<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DesignRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Existing catalog titles are design codes such as 1000 and 1013.
            'title'    => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'notes'    => ['nullable', 'string'],
            'link'     => ['nullable', 'url', 'max:500'],
            'image'    => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => __('validation.custom.title.required'),
            'title.regex'    => __('validation.custom.title.regex'),
            'subtitle.regex' => __('validation.custom.subtitle.regex'),
            'image.image'    => __('validation.custom.image.image'),
            'image.mimes'    => __('validation.custom.image.mimes'),
            'image.max'      => __('validation.custom.image.max'),
            'link.url'       => __('validation.custom.link.url'),
        ];
    }
}
