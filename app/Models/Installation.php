<?php

namespace App\Models;

use App\Support\LicenseCode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The whole installation's settings, one row: the brand an admin sets, the
 * installation code a DBADB licence is bought for, and that licence (its
 * LicenseCode and date, valid until a year after the date). The palette holds only the colours that differ from the default look, by token
 * name; the logo is a WebP on the request images disk, served publicly (the
 * sign-in page shows it). Reading never writes: without a row, `current()` is
 * an unsaved default.
 *
 * @property array<string, string> $palette
 * @property string|null $installation_code
 * @property CarbonImmutable|null $license_date
 * @property CarbonImmutable|null $license_accepted_at
 * @property string|null $license_version
 * @property string|null $license_accepted_by
 */
#[Fillable(['palette', 'logo_path', 'logo_width', 'logo_height', 'installation_code', 'license_code', 'license_date', 'license_accepted_at', 'license_version', 'license_accepted_by'])]
class Installation extends Model
{
    /** The brand colours an admin may set, as CSS custom property names. */
    public const PALETTE = ['pitch-black', 'pale-oak', 'rosy-copper', 'oak-brown'];

    /** The letters of an installation code: capital consonants; the website checks it by the same set. */
    private const CODE_LETTERS = 'BCDFGHJKLMNPQRSTVWXZ';

    protected $attributes = [
        'palette' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'palette' => 'array',
            'license_date' => 'immutable_date',
            'license_accepted_at' => 'immutable_datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new self;
    }

    /**
     * The installation with its code, made here the first time and never
     * changed: licences are signed for it. Locked, so two people asking at once
     * get the same one.
     */
    public static function withCode(): self
    {
        return DB::transaction(function (): self {
            if (! static::query()->exists()) {
                (new self)->save();
            }
            $installation = static::query()->orderBy('id')->lockForUpdate()->firstOrFail();
            if ($installation->installation_code === null) {
                $letters = array_map(
                    fn (): string => self::CODE_LETTERS[random_int(0, strlen(self::CODE_LETTERS) - 1)],
                    range(1, 6),
                );
                $installation->fill(['installation_code' => implode('', $letters)])->save();
            }

            return $installation;
        });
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
     * The last day the licence is valid, or null without one that verifies.
     */
    public function licenseExpiresOn(): ?CarbonImmutable
    {
        if ($this->license_code === null || $this->license_date === null || $this->installation_code === null) {
            return null;
        }
        $valid = LicenseCode::valid(
            $this->license_code,
            $this->installation_code,
            $this->license_date->toDateString(),
            (string) config('licence.public_key'),
        );

        return $valid ? self::licenseLastDay($this->license_date) : null;
    }

    /** A licence runs until a year after its date, that day included. */
    public static function licenseLastDay(CarbonImmutable $date): CarbonImmutable
    {
        return $date->addYear();
    }

    public function licensed(): bool
    {
        $expires = $this->licenseExpiresOn();

        return $expires !== null && ! $expires->endOfDay()->isPast();
    }
}
