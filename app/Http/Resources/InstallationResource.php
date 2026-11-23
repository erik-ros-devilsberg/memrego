<?php

namespace App\Http\Resources;

use App\Models\Installation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The installation for the SPA: the palette colours set (an object even when
 * empty, so the client reads a map), the logo, the license (whether and
 * through when, never the code) and the upload cap. With a viewer, also what
 * they may do (`can`); the SPA shell carries it without one.
 *
 * @mixin Installation
 */
class InstallationResource extends JsonResource
{
    public function __construct(Installation $installation, private readonly ?User $viewer = null)
    {
        parent::__construct($installation);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'palette' => (object) $this->resource->colours(),
            'logo' => $this->logo_path === null ? null : [
                'url' => $this->resource->logoUrl(),
                'width' => $this->logo_width,
                'height' => $this->logo_height,
            ],
            'license' => [
                'active' => $this->resource->licensed(),
                'expires_on' => $this->resource->licenseExpiresOn()?->toDateString(),
            ],
            // The upload cap, so the SPA refuses a too-large image before sending it.
            'uploads' => ['image_max_mb' => (int) config('limits.image_max_mb')],
            'can' => $this->when($this->viewer !== null, fn () => [
                'update' => $this->viewer?->can('update', $this->resource) ?? false,
            ]),
        ];
    }
}
