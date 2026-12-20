<?php

namespace App\Http\Controllers;

use App\Models\FeedbackCommentImage;
use App\Models\Scopes\FeedbackEnvironmentScope;
use App\Policies\FeedbackCommentImagePolicy;
use App\Support\FeedbackScreenshotStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve one image on a Feedback comment (#778, ADR-0029 §8, §9), the comment's twin of
 * {@see DownloadFeedbackScreenshotController}. The item page and its image viewer load it
 * inline; `?download=1` saves it as an attachment with its original filename. Every
 * request passes a policy check, as the hard rules require
 * ({@see FeedbackCommentImagePolicy}). Only a PNG, JPEG, WebP, or GIF goes inline, and
 * every response sends `nosniff` ({@see FeedbackScreenshotStorage::response()}).
 *
 * No access log, for the reason on the screenshot controller.
 *
 * Every environment serves it, Beta included (#1186, ADR-0035 §8). An image whose item is on
 * the other side of the shared feedback database does not bind, so it answers 404
 * ({@see FeedbackEnvironmentScope}).
 */
class DownloadFeedbackCommentImageController extends Controller
{
    public function __invoke(Request $request, FeedbackCommentImage $feedbackCommentImage, FeedbackScreenshotStorage $storage): StreamedResponse
    {
        Gate::authorize('download', $feedbackCommentImage);

        return $storage->response($feedbackCommentImage, $request->boolean('download'));
    }
}
