<?php

namespace App\Models;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An image on a request: a WebP file on a private disk. Nobody reaches the file
 * directly; readers get a short-lived signed URL (`url()`), which works the same
 * on the local disk and on S3. Deleting the row deletes the file.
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

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function url(): string
    {
        return static::disk()->temporaryUrl($this->path, now()->addMinutes((int) config('filesystems.request_images.ttl')));
    }

    /**
     * @return array{id: int, url: string, width: int, height: int, size: int}
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url(),
            'width' => $this->width,
            'height' => $this->height,
            'size' => $this->size,
        ];
    }
}
