<?php

namespace App\Http\Controllers;

use App\Models\Source;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serves a source's uploaded file (private disk) to logged-in users. */
class SourceFileController extends Controller
{
    public function __invoke(Source $source): StreamedResponse
    {
        abort_unless($source->file_path && Storage::disk('local')->exists($source->file_path), 404);

        return Storage::disk('local')->response($source->file_path, $source->file_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
