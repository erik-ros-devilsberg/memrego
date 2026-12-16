<?php

namespace App\Http\Requests;

use App\Models\Installation;
use App\Support\LicenseCode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A DBADB licence from the Memrego website: its code and its date. The code
 * must be signed for this installation and that date, and not have expired.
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
            // Longer than a code, as it may be typed in groups.
            'code' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function after(): callable
    {
        return function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $refusal = $this->refusal(Installation::current()->installation_code);
            if ($refusal !== null) {
                $validator->errors()->add('code', $refusal);
            }
        };
    }

    public function code(): string
    {
        return LicenseCode::normalise((string) $this->input('code'));
    }

    public function licenseDate(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->input('date'));
    }

    private function refusal(?string $installationCode): ?string
    {
        if ($installationCode === null) {
            return 'This installation has no installation code yet, so this licence was not bought for it.';
        }
        $date = $this->licenseDate();
        if (! LicenseCode::valid($this->code(), $installationCode, $date->toDateString(), (string) config('licence.public_key'))) {
            return "This licence code is not valid for installation {$installationCode} and this licence date.";
        }
        $expires = Installation::licenseLastDay($date);

        return $expires->endOfDay()->isPast() ? "This licence expired on {$expires->toDateString()}." : null;
    }
}
