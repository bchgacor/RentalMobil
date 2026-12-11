<?php

namespace App\Http\Requests\Api;

class CariTempatRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['q' => ['required', 'string', 'min:3', 'max:100']];
    }

    public function messages(): array
    {
        return [
            'q.required' => 'Kata pencarian wajib diisi',
            'q.string' => 'Kata pencarian harus berupa teks',
            'q.min' => 'Kata pencarian minimal 3 karakter',
            'q.max' => 'Kata pencarian maksimal 100 karakter',
        ];
    }
}
