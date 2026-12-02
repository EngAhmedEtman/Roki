<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrintProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() && $this->user()?->isActive();
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'client_name' => ['nullable', 'string', 'max:120'],
            'client_phone' => ['nullable', 'string', 'max:50'],
            'version' => ['required', 'integer', 'min:0'],
            'document' => ['required', 'array:width_cm,height_cm,background_asset_id,background_mode,paper_color,layers'],
            'document.width_cm' => ['required', 'numeric', 'between:0.5,100'],
            'document.height_cm' => ['required', 'numeric', 'between:0.5,100'],
            'document.background_asset_id' => ['nullable', 'uuid', 'exists:print_assets,id'],
            'document.background_mode' => ['required', Rule::in(['contain', 'cover'])],
            'document.paper_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'document.layers' => ['present', 'array', 'max:60'],
            'document.layers.*' => ['array:id,type,label,text,x,y,font_size,font_family,bold,color,align,direction,width,symbol,size_cm,asset_id'],
            'document.layers.*.id' => ['required', 'uuid', 'distinct'],
            'document.layers.*.type' => ['required', Rule::in(['text', 'icon', 'image'])],
            'document.layers.*.label' => ['required', 'string', 'max:100'],
            'document.layers.*.text' => ['nullable', 'string', 'max:2000'],
            'document.layers.*.x' => ['required', 'numeric', 'between:0,100'],
            'document.layers.*.y' => ['required', 'numeric', 'between:0,100'],
            'document.layers.*.font_size' => ['required', 'numeric', 'between:1,200'],
            'document.layers.*.font_family' => ['required', Rule::in(['tajawal', 'amiri'])],
            'document.layers.*.bold' => ['required', 'boolean'],
            'document.layers.*.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'document.layers.*.align' => ['required', Rule::in(['center', 'right', 'left'])],
            'document.layers.*.direction' => ['required', Rule::in(['rtl', 'ltr'])],
            'document.layers.*.width' => ['required', 'numeric', 'between:1,100'],
            'document.layers.*.symbol' => ['required', Rule::in(['heart', 'star', 'flower', 'rings'])],
            'document.layers.*.size_cm' => ['required', 'numeric', 'between:0.1,50'],
            'document.layers.*.asset_id' => ['nullable', 'required_if:document.layers.*.type,image', 'uuid', 'exists:print_assets,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'اكتب اسم السجل قبل الحفظ.',
            'document.width_cm.between' => 'العرض لازم يكون بين نصف سم و100 سم.',
            'document.height_cm.between' => 'الارتفاع لازم يكون بين نصف سم و100 سم.',
            'document.layers.max' => 'الحد الأقصى 60 عنصر في التصميم.',
            'document.background_asset_id.exists' => 'الخلفية غير موجودة. ارفعها مرة أخرى.',
        ];
    }
}
