<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Models\OccasionRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A guest acting on their own occasion request's deposit (status check,
 * fresh payment page). Nobody else's request — not even to learn it exists.
 */
class OccasionRequestOwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $occasionRequest = $this->route('occasionRequest');

        return $occasionRequest instanceof OccasionRequest
            && $this->user() !== null
            && $occasionRequest->user_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
