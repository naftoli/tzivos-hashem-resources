<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BiurTefillah;
use App\Support\CurrentSite;
use App\Support\UploadFiles;
use Illuminate\Http\Request;

/** Biur Tefillah: each grade, the PDF that is there now, and an upload that replaces it. */
class BiurTefillahController extends Controller
{
    public function index()
    {
        $block = BiurTefillah::blockForSite(CurrentSite::id());
        if ($block?->page) {
            return redirect()->route('admin.pages.block.files', [$block->page, $block]);
        }

        return view('admin.biur-tefillah.index', ['grades' => BiurTefillah::rows()]);
    }

    /** The PDF currently saved for this grade. */
    public function file(string $grade)
    {
        $grade = $this->grade($grade);
        $path = BiurTefillah::path($grade);
        abort_unless(is_file($path), 404);
        $name = str_replace(['"', "\r", "\n"], '', BiurTefillah::displayName($grade));

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'"',
        ]);
    }

    /**
     * A new PDF for this grade. When one is already there, Replace (the same choice as a page PDF)
     * puts the new one in its place and keeps the old one so it can be restored. Adding a second
     * PDF beside it does not fit: the site opens one file per grade.
     */
    public function update(Request $request, string $grade)
    {
        $grade = $this->grade($grade);
        $rules = [
            'pdf' => UploadFiles::pdf(),
        ];
        $messages = UploadFiles::pdfMessages();
        $replacing = BiurTefillah::exists($grade);
        if ($replacing) {
            $rules['mode'] = ['required', 'in:replace'];
            $messages['mode.required'] = 'Choose Replace.';
            $messages['mode.in'] = 'Choose Replace.';
        }
        $request->validate($rules, $messages);

        $name = BiurTefillah::replace($grade, $request->file('pdf'), $request->user()->id);

        return back()->with('status', ($replacing ? 'Replaced it with ' : 'Uploaded ').$name.($replacing ? '.' : ' for '.BiurTefillah::GRADES[$grade].'.'));
    }

    public function restore(string $grade)
    {
        $grade = $this->grade($grade);
        abort_unless(BiurTefillah::hasPrevious($grade), 404);
        $name = BiurTefillah::restore($grade);

        return back()->with('status', 'Restored '.$name.' for '.BiurTefillah::GRADES[$grade].'.');
    }

    private function grade(string $grade): string
    {
        abort_unless(BiurTefillah::known($grade), 404);

        return $grade;
    }
}
