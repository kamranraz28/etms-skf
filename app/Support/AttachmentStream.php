<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve stored attachments either inline (for the preview pane) or as a
 * download when ?download=1 is present.
 */
class AttachmentStream
{
    public static function response(Request $request, string $path, string $name): StreamedResponse
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        if ($request->boolean('download')) {
            return $disk->download($path, $name);
        }

        return $disk->response($path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }
}
