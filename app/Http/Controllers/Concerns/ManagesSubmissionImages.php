<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\StoreSubmissionImageRequest;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Support\WebpEncoder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Adding and removing a request's images, shared by the human and agent
 * controllers so both surfaces store them the same way. The caller authorises
 * (`update` on the submission) first.
 */
trait ManagesSubmissionImages
{
    protected function addImage(StoreSubmissionImageRequest $request, Submission $submission): SubmissionImage
    {
        try {
            $webp = WebpEncoder::encode($request->file('image')->get());
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['image' => 'The image could not be read.']);
        }

        $path = "request-images/{$submission->project_id}/{$submission->id}/".Str::uuid().'.webp';
        SubmissionImage::disk()->put($path, $webp['data']);

        $image = $submission->images()->create(['path' => $path] + collect($webp)->except('data')->all());
        // An image is part of its request: touching it saves the request, so it is notified.
        $submission->touch();

        return $image;
    }

    /**
     * The image file, for whoever may see the request (the caller authorises).
     * An image never changes (a new one gets a new id), so the browser keeps it.
     */
    protected function serveImage(SubmissionImage $image): StreamedResponse
    {
        return SubmissionImage::disk()->response($image->path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /**
     * The request's images, each linked to its endpoint on the caller's surface.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function presentImages(Submission $submission, string $route): array
    {
        return $submission->loadMissing('images')->images
            ->map(fn (SubmissionImage $image) => $image->present(route($route, [$submission->project, $submission, $image])))
            ->all();
    }

    protected function removeImage(Submission $submission, SubmissionImage $image): void
    {
        $image->delete();
        $submission->touch();
    }
}
