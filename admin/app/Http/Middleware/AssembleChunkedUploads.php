<?php

namespace App\Http\Middleware;

use App\Support\ChunkedUploads;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * For an upload form whose file(s) were sent in pieces: the form carries chunked[<field>][] ids instead of the file.
 * The pieces are put back together and set as the request's file(s) for <field>, so the controller's own checks and
 * saving run unchanged. Usage: ->middleware('chunked:files,many') for a list of files, 'chunked:pdf' for one file.
 */
class AssembleChunkedUploads
{
    public function handle(Request $request, Closure $next, string $field, string $mode = 'one'): Response
    {
        $ids = array_values(array_filter((array) $request->input('chunked.'.$field, []), fn ($id) => is_string($id) && $id !== ''));
        $user = $request->user();
        if ($ids === [] || ! $user) {
            return $next($request);
        }

        try {
            $files = [];
            foreach ($ids as $id) {
                if (! ChunkedUploads::validId($id)) {
                    throw ValidationException::withMessages([$field => 'The file did not arrive in full. Upload it again.']);
                }
                $files[] = ChunkedUploads::assemble($user->id, $id, $field);
            }
            $request->files->set($field, $mode === 'many' ? $files : $files[0]);

            return $next($request);
        } finally {
            foreach ($ids as $id) {
                ChunkedUploads::forget($user->id, $id);   // the saved copy is made already; the pieces are not needed
            }
        }
    }
}
