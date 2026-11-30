<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Admin records that the rest of an occasion's price was paid outside the
 * app. The final price is optional and entered in SAR.
 */
class MarkOccasionFullyPaidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'final_price' => ['nullable', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'],
        ];
    }

    /** The final price in halalas, or null when the admin left it empty. */
    public function finalPriceMinor(): ?int
    {
        $value = $this->validated('final_price');

        return $value === null || $value === '' ? null : (int) round(((float) $value) * 100);
    }
}
