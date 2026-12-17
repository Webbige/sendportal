<?php

declare(strict_types=1);

namespace App\Http\Requests\AiMailing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateMailingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'brief' => ['required', 'string', 'min:10', 'max:4000'],
            'tone' => ['nullable', 'string', 'max:80'],
            'language' => ['nullable', 'string', Rule::in(['en', 'nl', 'EN', 'NL'])],
        ];
    }

    /**
     * @return array{brief: string, tone: string|null, language: string}
     */
    public function mailingInput(): array
    {
        return [
            'brief' => (string) $this->input('brief'),
            'tone' => $this->filled('tone') ? (string) $this->input('tone') : null,
            'language' => strtolower((string) ($this->input('language') ?: 'en')),
        ];
    }
}
