<?php

namespace App\Http\Requests;

use App\Support\LicenseCode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A DBADB license code, for someone who paid offline or got a waiver. It must
 * be a code (LicenseCode) and not yet expired; it is stored as the canonical
 * upper-case code.
 */
class UpdateInstallationLicenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Policy gate runs in the controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', function (string $attribute, mixed $value, Closure $fail) {
                $expires = LicenseCode::expiry((string) $value);
                if ($expires === null) {
                    $fail('This is not a license code.');
                } elseif ($expires->endOfDay()->isPast()) {
                    $fail("This code expired on {$expires->toDateString()}.");
                }
            }],
        ];
    }

    public function code(): string
    {
        return strtoupper(trim((string) $this->validated('code')));
    }
}
