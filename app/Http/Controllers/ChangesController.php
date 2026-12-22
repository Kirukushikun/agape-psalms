<?php

namespace App\Http\Controllers;

use App\Support\Revisions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The pull half of "someone changed this": a phone that missed the broadcast asks for the newest versions. */
class ChangesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $keys = array_slice(array_filter(explode(',', (string) $request->query('keys'))), 0, 60);

        return response()->json(Revisions::read($keys))->header('Cache-Control', 'no-store');
    }
}
