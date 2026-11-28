<?php

namespace App\Http\Controllers\Concerns;

use App\Events\ProjectChanged;
use App\Http\Requests\StoreSubmissionImageRequest;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Support\ImageTooLarge;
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
            $webp = WebpEncoder::encode((string) $request->file('image')->get(), (int) config('limits.image_max_megapixels'));
        } catch (ImageTooLarge $tooLarge) {
            throw ValidationException::withMessages(['image' => $tooLarge->getMessage()]);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['image' => 'The image could not be read.']);
        }

        $path = "request-images/{$submission->project_id}/{$submission->id}/".Str::uuid().'.webp';
        SubmissionImage::disk()->put($path, $webp['data']);

        $image = $submission->images()->create(['path' => $path] + collect($webp)->except('data')->all());
        // An image is part of its request: adding one changes the request.
        $submission->touch();
        ProjectChanged::send($submission->project, $submission);

        return $image;
    }

    /**
     * The image file, for whoever may see the request (the caller authorises).
     * An image never changes (a new one gets a new id), so the browser keeps it.
     * A row whose file is gone from the disk is a 404, not a 500.
     */
    protected function serveImage(SubmissionImage $image): StreamedResponse
    {
        abort_unless(SubmissionImage::disk()->exists($image->path), 404);

        return SubmissionImage::disk()->response($image->path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    protected function removeImage(Submission $submission, SubmissionImage $image): void
    {
        $image->delete();
        $submission->touch();
        ProjectChanged::send($submission->project, $submission);
    }
}
