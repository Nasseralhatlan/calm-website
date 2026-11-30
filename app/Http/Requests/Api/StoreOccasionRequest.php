<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The occasions wizard payload. `occasion_type` is the one field we store as a
 * column (it's what we slice demand by); `details()` folds everything else into
 * the json blob. Validation stays deliberately loose on the option keys — the
 * wizard's catalogue changes while we test, and rejecting a lead because the
 * app shipped a new chip first would be the worst possible failure.
 */
class StoreOccasionRequest extends FormRequest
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
            'occasion_type' => ['required', 'string', 'max:64'],
            // Free text, expected when occasion_type is 'other'.
            'occasion_type_other' => ['nullable', 'string', 'max:80'],
            'needs' => ['nullable', 'array', 'max:32'],
            'needs.*' => ['string', 'max:64'],
            'needs_other' => ['nullable', 'string', 'max:300'],
            'guests' => ['required', 'integer', 'min:1', 'max:99999'],
            'venue_status' => ['nullable', 'string', 'in:have,help'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // Planning flow (app). Optional because the web wizard doesn't ask
            // them, but strict when sent: these are real columns the events
            // team works from, not loose blob answers.
            'color_theme' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(config('occasions.themes')))],
            'event_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'items' => ['sometimes', 'array', 'min:1', 'max:'.count(config('occasions.items'))],
            'items.*' => ['string', 'distinct', Rule::in(array_keys(config('occasions.items')))],
            'estimate_min' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'estimate_max' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000', 'gte:estimate_min'],
            // The app also sends `deposit_sar`. It's deliberately not a rule:
            // the deposit always comes from config, never from the client.
        ];
    }

    /**
     * The planning-flow columns, ready for the model.
     *
     * @return array{color_theme: ?string, event_date: ?string, items: ?list<string>, estimate_min_sar: ?int, estimate_max_sar: ?int}
     */
    public function plan(): array
    {
        $v = $this->validated();

        return [
            'color_theme' => $v['color_theme'] ?? null,
            'event_date' => $v['event_date'] ?? null,
            'items' => isset($v['items']) ? array_values($v['items']) : null,
            'estimate_min_sar' => isset($v['estimate_min']) ? (int) $v['estimate_min'] : null,
            'estimate_max_sar' => isset($v['estimate_max']) ? (int) $v['estimate_max'] : null,
        ];
    }

    /**
     * Everything the wizard collected beyond the occasion type, ready for the
     * `details` column. Empty answers are dropped so the blob stays readable in
     * the admin table.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $v = $this->validated();

        return array_filter([
            'occasion_type_other' => $v['occasion_type_other'] ?? null,
            'needs' => $v['needs'] ?? [],
            'needs_other' => $v['needs_other'] ?? null,
            'guests' => (int) $v['guests'],
            'venue_status' => $v['venue_status'] ?? null,
            'notes' => $v['notes'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');
    }
}
