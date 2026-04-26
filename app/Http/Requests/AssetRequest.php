<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('symbol')) {
            $this->merge(['symbol' => strtoupper(trim((string) $this->input('symbol')))]);
        }
        if ($this->filled('quote_id')) {
            $this->merge(['quote_id' => strtolower(trim((string) $this->input('quote_id')))]);
        }
    }

    public function rules(): array
    {
        $assetId = $this->route('asset')?->id;

        return [
            'symbol' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9.]*$/',
            ],
            'name' => ['required', 'string', 'max:200'],
            'quote_id' => [
                'nullable',
                'string',
                'max:40',
                'regex:/^[a-z0-9][a-z0-9._-]*$/',
                Rule::unique('assets', 'quote_id')->ignore($assetId),
            ],
            'icon_url' => ['nullable', 'string', 'url', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'symbol.regex' => 'シンボルは英大文字・数字・ドットのみで入力してください（先頭は英数字）。',
            'quote_id.regex' => 'Stooq quote_id は英小文字・数字・ドット・ハイフン・アンダースコアのみで入力してください（例: 7203.jp, aapl.us）。',
        ];
    }

    public function attributes(): array
    {
        return [
            'symbol' => 'シンボル',
            'name' => '銘柄名',
            'quote_id' => 'Stooq quote_id',
            'icon_url' => 'アイコンURL',
        ];
    }
}
