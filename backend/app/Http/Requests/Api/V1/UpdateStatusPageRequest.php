<?php

namespace App\Http\Requests\Api\V1;

use App\Models\StatusPage;
use App\Services\StatusPages\PublicTextSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateStatusPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $prepared = [];

        if ($this->has('name') && is_string($this->input('name'))) {
            $prepared['name'] = trim($this->input('name'));
        }

        if ($this->has('slug') && is_string($this->input('slug'))) {
            $prepared['slug'] = Str::lower(trim($this->input('slug')));
        }

        if ($this->has('brand_primary_color') && is_string($this->input('brand_primary_color'))) {
            $prepared['brand_primary_color'] = strtoupper(trim($this->input('brand_primary_color')));
        }

        if ($this->has('brand_accent_color') && is_string($this->input('brand_accent_color'))) {
            $prepared['brand_accent_color'] = strtoupper(trim($this->input('brand_accent_color')));
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var ?StatusPage $page */
        $page = $this->route('statusPage');
        $reserved = config('status_pages.reserved_slugs', []);

        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'slug' => [
                'required',
                'string',
                'min:2',
                'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn($reserved),
                Rule::unique('status_pages', 'slug')->ignore($page?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'organization_name' => ['nullable', 'string', 'max:120'],
            'brand_primary_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'seo_title' => ['nullable', 'string', 'max:160'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'is_published' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function statusPageAttributes(): array
    {
        $validated = $this->validated();

        $attributes = [
            'name' => PublicTextSanitizer::cleanRequired($validated['name']),
            'slug' => $validated['slug'],
            'description' => PublicTextSanitizer::clean($validated['description'] ?? null),
            'organization_name' => PublicTextSanitizer::clean($validated['organization_name'] ?? null),
            'brand_primary_color' => $validated['brand_primary_color'] ?? StatusPage::DEFAULT_PRIMARY_COLOR,
            'brand_accent_color' => $validated['brand_accent_color'] ?? StatusPage::DEFAULT_ACCENT_COLOR,
            'seo_title' => PublicTextSanitizer::clean($validated['seo_title'] ?? null),
            'seo_description' => PublicTextSanitizer::clean($validated['seo_description'] ?? null),
        ];

        if (array_key_exists('is_published', $validated)) {
            $attributes['is_published'] = (bool) $validated['is_published'];
        }

        if (array_key_exists('is_public', $validated)) {
            $attributes['is_public'] = (bool) $validated['is_public'];
        }

        return $attributes;
    }
}
