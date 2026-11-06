<?php

namespace App\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An image on a request: a WebP file on a private disk. Nobody reaches the file
 * directly; readers get it through the request's image endpoint, which checks
 * they may see the request. Deleting the row deletes the file.
 *
 * @property-read Submission $submission
 */
#[Fillable(['submission_id', 'path', 'width', 'height', 'size'])]
class SubmissionImage extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (SubmissionImage $image) => static::disk()->delete($image->path));
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.request_images.disk'));
    }

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /**
     * `$url` is the image's endpoint on the caller's surface (human or agent).
     *
     * @return array{id: int, url: string, width: int, height: int, size: int}
     */
    public function present(string $url): array
    {
        return [
            'id' => $this->id,
            'url' => $url,
            'width' => $this->width,
            'height' => $this->height,
            'size' => $this->size,
        ];
    }
}
