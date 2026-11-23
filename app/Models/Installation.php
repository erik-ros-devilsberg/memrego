<?php

namespace App\Models;

use App\Support\LicenseCode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The whole installation's settings, one row: the brand an admin sets, and the
 * DBADB license (a LicenseCode, valid through its date). The
 * palette holds only the colours that differ from the default look, by token
 * name; the logo is a WebP on the request images disk, served publicly (the
 * sign-in page shows it). Reading never writes: without a row, `current()` is
 * an unsaved default.
 *
 * @property array<string, string> $palette
 */
#[Fillable(['palette', 'logo_path', 'logo_width', 'logo_height', 'license_code'])]
class Installation extends Model
{
    /** The brand colours an admin may set, as CSS custom property names. */
    public const PALETTE = ['pitch-black', 'pale-oak', 'rosy-copper', 'oak-brown'];

    protected $attributes = [
        'palette' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'palette' => 'array',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new self;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.request_images.disk'));
    }

    /**
     * The logo's public address, versioned by its file so a new logo is a new
     * URL and the browser may keep each one for good.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null
            ? null
            : route('api.installation.logo.show', ['v' => pathinfo($this->logo_path, PATHINFO_FILENAME)], false);
    }

    /**
     * The saved colours still on offer: one dropped from the palette may linger in
     * a saved row.
     *
     * @return array<string, string>
     */
    public function colours(): array
    {
        return array_intersect_key($this->palette ?? [], array_flip(self::PALETTE));
    }

    /**
     * The last day the license is valid, or null without one.
     */
    public function licenseExpiresOn(): ?CarbonImmutable
    {
        return $this->license_code === null ? null : LicenseCode::expiry($this->license_code);
    }

    public function licensed(): bool
    {
        $expires = $this->licenseExpiresOn();

        return $expires !== null && ! $expires->endOfDay()->isPast();
    }

    /**
     * @return array{palette: object, logo: array{url: string|null, width: int|null, height: int|null}|null, license: array{active: bool, expires_on: string|null}, uploads: array{image_max_mb: int}}
     */
    public function present(): array
    {
        return [
            // An object even when empty, so the client reads a map.
            'palette' => (object) $this->colours(),
            'logo' => $this->logo_path === null ? null : [
                'url' => $this->logoUrl(),
                'width' => $this->logo_width,
                'height' => $this->logo_height,
            ],
            // Whether and through when, never the code itself.
            'license' => [
                'active' => $this->licensed(),
                'expires_on' => $this->licenseExpiresOn()?->toDateString(),
            ],
            // The upload cap, so the SPA refuses a too-large image before sending it.
            'uploads' => ['image_max_mb' => (int) config('limits.image_max_mb')],
        ];
    }
}
