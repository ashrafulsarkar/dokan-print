<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A CV from the builder (Phase 5). The form sends its fields as one JSON string `cv`
 * (nested lists in multipart are clumsy) plus an optional `photo` file.
 */
class CvRequest extends FormRequest
{
    public const TEMPLATES = ['classic', 'modern', 'compact'];

    protected function prepareForValidation(): void
    {
        $cv = json_decode((string) $this->input('cv'), true);
        $this->merge(['cv' => is_array($cv) ? $cv : []]);

        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize((string) $this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        $text = fn (int $max) => ['nullable', 'string', 'max:'.$max];

        return [
            'cv' => ['required', 'array'],
            'cv.template' => ['required', Rule::in(self::TEMPLATES)],
            'cv.language' => ['required', Rule::in(['bn', 'en'])],
            'cv.name' => ['required', 'string', 'max:100'],
            'cv.title' => $text(100),
            'cv.phone' => $text(30),
            'cv.email' => ['nullable', 'email', 'max:100'],
            'cv.address' => $text(250),
            'cv.permanent_address' => $text(250),
            'cv.father' => $text(100),
            'cv.mother' => $text(100),
            'cv.dob' => $text(30),
            'cv.nid' => $text(30),
            'cv.gender' => $text(20),
            'cv.religion' => $text(30),
            'cv.marital' => $text(30),
            'cv.nationality' => $text(40),
            'cv.objective' => $text(1000),
            'cv.skills' => $text(800),
            'cv.languages' => $text(200),
            'cv.education' => ['nullable', 'array', 'max:8'],
            'cv.education.*.exam' => ['required', 'string', 'max:100'],
            'cv.education.*.institute' => $text(150),
            'cv.education.*.board' => $text(60),
            'cv.education.*.year' => $text(10),
            'cv.education.*.result' => $text(30),
            'cv.experience' => ['nullable', 'array', 'max:8'],
            'cv.experience.*.title' => ['required', 'string', 'max:100'],
            'cv.experience.*.org' => $text(150),
            'cv.experience.*.from' => $text(20),
            'cv.experience.*.to' => $text(20),
            'cv.experience.*.details' => $text(600),
            'cv.references' => ['nullable', 'array', 'max:3'],
            'cv.references.*.name' => ['required', 'string', 'max:100'],
            'cv.references.*.details' => $text(250),
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            // Order details (not printed on the CV)
            'copies' => ['nullable', 'integer', 'min:1', 'max:50'],
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'note' => $text(500),
            'counter_id' => ['nullable', 'integer'],
            'turnstile_token' => $text(4096),
        ];
    }

    public function attributes(): array
    {
        return [
            'cv.name' => __('ui.cv.name'),
            'cv.education.*.exam' => __('ui.cv.exam'),
            'cv.experience.*.title' => __('ui.cv.job_title'),
            'cv.references.*.name' => __('ui.cv.ref_name'),
        ];
    }
}
