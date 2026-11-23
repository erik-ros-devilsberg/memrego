<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInstallationLogoRequest;
use App\Http\Requests\UpdateInstallationLicenseRequest;
use App\Http\Requests\UpdateInstallationRequest;
use App\Models\Installation;
use App\Support\Audit;
use App\Support\ImageTooLarge;
use App\Support\LicenseCode;
use App\Support\WebpEncoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The installation's brand and license: anyone signed in reads them, an admin
 * sets the palette and the logo; anyone signed in licenses it, an admin removes
 * the license. It belongs to no project, so no project notification
 * is sent: the brand applies on the next page load (the admin's own tab
 * applies it at once).
 */
class InstallationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('view', $installation);

        return $this->respond($request, $installation, 200);
    }

    public function update(UpdateInstallationRequest $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('update', $installation);

        $installation->fill(['palette' => $request->palette()])->save();

        return $this->respond($request, $installation, 200);
    }

    /**
     * A new logo replaces the old one; the old file is deleted here, after
     * the new one is saved.
     */
    public function storeLogo(StoreInstallationLogoRequest $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('update', $installation);

        try {
            $webp = WebpEncoder::encode((string) $request->file('logo')->get(), (int) config('limits.image_max_megapixels'));
        } catch (ImageTooLarge $tooLarge) {
            throw ValidationException::withMessages(['logo' => $tooLarge->getMessage()]);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['logo' => 'The logo could not be read.']);
        }

        $old = $installation->logo_path;
        $path = 'installation/logo-'.Str::uuid().'.webp';
        Installation::disk()->put($path, $webp['data']);
        $installation->fill(['logo_path' => $path, 'logo_width' => $webp['width'], 'logo_height' => $webp['height']])->save();
        if ($old !== null) {
            Installation::disk()->delete($old);
        }

        return $this->respond($request, $installation, 201);
    }

    public function destroyLogo(Request $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('update', $installation);

        $old = $installation->logo_path;
        if ($installation->exists) {
            $installation->fill(['logo_path' => null, 'logo_width' => null, 'logo_height' => null])->save();
        }
        if ($old !== null) {
            Installation::disk()->delete($old);
        }

        return $this->respond($request, $installation, 200);
    }

    public function updateLicense(UpdateInstallationLicenseRequest $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('license', $installation);

        $installation->fill(['license_code' => $request->code()])->save();
        $this->auditLicense($request, 'license.entered', $installation);

        return $this->respond($request, $installation, 200);
    }

    /**
     * The payment is mocked: paying always succeeds and licenses the
     * installation for a year, from the last day of an active license or else
     * from today.
     */
    public function payLicense(Request $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('license', $installation);

        $from = $installation->licensed() ? $installation->licenseExpiresOn() : null;
        $installation->fill(['license_code' => LicenseCode::make(($from ?? today()->toImmutable())->addYear())])->save();
        $this->auditLicense($request, 'license.paid', $installation);

        return $this->respond($request, $installation, 201);
    }

    public function destroyLicense(Request $request): JsonResponse
    {
        $installation = Installation::current();
        $this->authorize('update', $installation);

        if ($installation->exists) {
            $installation->fill(['license_code' => null])->save();
            $this->auditLicense($request, 'license.removed', $installation);
        }

        return $this->respond($request, $installation, 200);
    }

    /**
     * The logo file, public: the sign-in page shows it before anyone signs
     * in. Its URL changes with the file, so the browser keeps it for good.
     */
    public function showLogo(): StreamedResponse
    {
        $path = Installation::current()->logo_path;
        abort_if($path === null || ! Installation::disk()->exists($path), 404);

        return Installation::disk()->response($path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function respond(Request $request, Installation $installation, int $status): JsonResponse
    {
        return response()->json(['data' => $installation->present() + [
            'can' => ['update' => $this->actor($request)->can('update', $installation)],
        ]], $status);
    }

    /** A license change, with the date it now runs through; never the code. */
    private function auditLicense(Request $request, string $action, Installation $installation): void
    {
        Audit::record($request, $action, $installation, [
            'expires_on' => $installation->licenseExpiresOn()?->toDateString(),
        ]);
    }
}
