<?php

namespace App\Http\Controllers;

use App\Support\Ortschaften;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The whole locality directory as compact JSON; the browser loads it once and searches it itself. */
class OrtschaftenController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $pfad = Ortschaften::pfad();
        $etag = '"'.(is_file($pfad) ? md5_file($pfad) : 'leer').'"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        // [postcode, place, country]; canton and language stay on the server.
        $liste = array_map(fn ($o) => [$o['plz'], $o['ort'], $o['land']], Ortschaften::alle());

        return response()->json(['quelle' => '©swisstopo', 'ortschaften' => $liste])
            ->header('Cache-Control', 'public, max-age=86400')
            ->header('ETag', $etag);
    }
}
