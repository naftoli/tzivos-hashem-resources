<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ChunkedUploads;
use Illuminate\Http\Request;

/** One piece of a big file (see App\Support\ChunkedUploads). HQ admin and HQ staff only (the routes' own checks apply when the form is sent). */
class ChunkedUploadController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'id' => ['required', 'regex:/^[A-Za-z0-9]{16,64}$/'],
            'index' => ['required', 'integer', 'min:0', 'lt:total'],
            'total' => ['required', 'integer', 'min:1', 'max:'.ChunkedUploads::MAX_PIECES],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:127'],
            'chunk' => ['required', 'file', 'max:'.ChunkedUploads::PIECE_MAX_KB],
        ]);
        ChunkedUploads::prune();

        $received = ChunkedUploads::store(
            $request->user()->id,
            $request->input('id'),
            (int) $request->input('index'),
            (int) $request->input('total'),
            (string) $request->input('name'),
            (string) $request->input('type', ''),
            $request->file('chunk'),
        );

        return response()->json(['ok' => true, 'received' => $received]);
    }
}
