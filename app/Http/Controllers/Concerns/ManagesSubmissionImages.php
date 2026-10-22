<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\StoreSubmissionImageRequest;
use App\Models\Submission;
use App\Models\SubmissionImage;
use App\Support\WebpEncoder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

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

        return $submission->images()->create(['path' => $path] + collect($webp)->except('data')->all());
    }
}
