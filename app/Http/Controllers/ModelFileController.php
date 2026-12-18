<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serverisse salvestatud (pööratud) mudel 3D-vaate jaoks.
 */
class ModelFileController extends Controller
{
    public function __invoke(string $token, string $file): BinaryFileResponse
    {
        abort_unless(Str::isUuid($token) && preg_match('/^\d{1,2}\.stl$/', $file), 404);

        $path = "models/{$token}/{$file}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'model/stl',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
