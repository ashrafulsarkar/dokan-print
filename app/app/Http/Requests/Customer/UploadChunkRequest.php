<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class UploadChunkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $chunkKb = (int) ceil(config('dokanprint.chunk_bytes') / 1024) + 1;

        return [
            'upload_id' => ['nullable', 'string', 'size:26'],
            'kind' => ['required_without:upload_id', 'in:photo,document'],
            'name' => ['required_without:upload_id', 'string', 'max:255'],
            'size' => ['required_without:upload_id', 'integer', 'min:1'],
            'total_chunks' => ['required_without:upload_id', 'integer', 'min:1', 'max:1000'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', "max:{$chunkKb}"],
            // Sent with the last chunk (§13.2).
            'mask' => ['nullable', 'file', 'max:6144'],
            'final' => ['nullable', 'file', 'max:6144'],
            'thumb' => ['nullable', 'file', 'max:1024'],
            'photo_params' => ['nullable', 'string', 'max:20000'],
            'warnings' => ['nullable', 'string', 'max:2000'],
            'page_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
