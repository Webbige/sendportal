<?php

declare(strict_types=1);

namespace App\Http\Requests;

class EmbedSubscribeRequest extends PublicSubscribeRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'workspace' => ['required', 'string', 'max:64'],
        ]);
    }
}
