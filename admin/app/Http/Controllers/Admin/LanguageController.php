<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Translation;
use App\Models\Upload;
use App\Support\AccessForm;
use App\Support\CurrentSite;
use App\Support\FileLanguage;
use App\Support\SiteStrings;
use App\Support\TranslationSheet;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LanguageController extends Controller
{
    public function index()
    {
        $siteId = CurrentSite::id();

        return view('admin.languages.index', [
            'languages' => Language::query()->where('site_id', $siteId)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $name = SiteStrings::normalize((string) $request->input('name'));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Type the language name.']);
        }
        if (mb_strlen($name) > 80) {
            throw ValidationException::withMessages(['name' => 'Use a shorter name.']);
        }
        if (mb_strtolower($name) === 'english') {
            throw ValidationException::withMessages(['name' => 'English is already the language the site uses.']);
        }
        $siteId = CurrentSite::id();
        $taken = Language::query()->where('site_id', $siteId)->get()->contains(
            fn (Language $language) => mb_strtolower($language->name) === mb_strtolower($name)
        );
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'That language is already added.']);
        }

        $language = Language::create([
            'site_id' => $siteId,
            'name' => $name,
            'slug' => $this->slug($siteId, $name),
            'rtl' => FileLanguage::isRtl($name),
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.languages.show', $language)->with('status', "Added {$language->name}.");
    }

    public function show(Language $language)
    {
        $language = $this->language($language);
        $name = mb_strtolower($language->name);
        $files = Upload::query()
            ->where('site_id', $language->site_id)
            ->where(function ($q) use ($language, $name) {
                $q->where('language_id', $language->id)
                    ->orWhereRaw('lower(language_label) = ?', [$name]);
            })
            ->latest()
            ->get();

        return view('admin.languages.show', [
            'language' => $language,
            'files' => $files,
            'choices' => FileLanguage::choices($language->site_id),
            'missing' => $language->missingEnglishCount(),
        ]);
    }

    public function sheet(Language $language)
    {
        $language = $this->language($language);
        $bytes = TranslationSheet::build(SiteStrings::forSite($language->site_id));
        $filename = (Str::slug($language->name) ?: 'language').'.xlsx';

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function upload(Request $request, Language $language)
    {
        $language = $this->language($language);
        $request->validate([
            'sheet' => ['nullable', 'file', 'max:20480'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'max:102400'],
        ]);
        if (! $request->hasFile('sheet') && ! $request->hasFile('files')) {
            throw ValidationException::withMessages(['sheet' => 'Upload the filled-in sheet, the translated files, or both.']);
        }

        $savedFiles = 0;
        DB::transaction(function () use ($request, $language, &$savedFiles) {
            if ($request->hasFile('sheet')) {
                $this->importSheet($request, $language);
            }
            foreach ($request->file('files', []) as $file) {
                $this->keepFile($request, $language, $file);
                $savedFiles++;
            }
        });

        $parts = [];
        if ($request->hasFile('sheet')) {
            $parts[] = 'the sheet';
        }
        if ($savedFiles > 0) {
            $parts[] = $savedFiles === 1 ? '1 file' : $savedFiles.' files';
        }

        return redirect()
            ->route('admin.languages.show', $language)
            ->with('status', 'Uploaded '.implode(' and ', $parts).' for '.$language->name.'.');
    }

    public function updateFile(Request $request, Language $language, Upload $upload)
    {
        $language = $this->language($language);
        abort_unless($upload->site_id === $language->site_id, 404);
        $this->assign($request, $upload);

        return redirect()->route('admin.languages.show', $language)->with('status', "Saved the language for {$upload->original_name}.");
    }

    public function assign(Request $request, Upload $upload): void
    {
        $choices = FileLanguage::choices((int) $upload->site_id);
        $label = $request->input('language_label');
        if ($label === null) {
            $label = '';
        }
        if (! is_string($label) || ($label !== '' && ! in_array($label, $choices, true))) {
            throw ValidationException::withMessages(['language_label' => 'Choose a language from the list.']);
        }
        FileLanguage::assign($upload, $label === '' ? null : $label);
    }

    private function importSheet(Request $request, Language $language): void
    {
        $file = $request->file('sheet');
        $catalog = SiteStrings::forSite($language->site_id);
        try {
            $rows = TranslationSheet::read($file->getPathname(), $catalog);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['sheet' => $e->getMessage()]);
        }
        $language->translations()->delete();
        foreach ($rows as $row) {
            Translation::create([
                'language_id' => $language->id,
                'source_key' => $row['key'],
                'english' => $row['english'],
                'translation' => $row['translation'],
            ]);
        }
        $language->sheetUsers()->syncWithoutDetaching([$request->user()->id]);
    }

    private function keepFile(Request $request, Language $language, UploadedFile $file): void
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $stored = $file->storeAs('uploads/languages/'.$language->id, Str::random(8).'-'.$name, 'public');
        $upload = Upload::create([
            'site_id' => $language->site_id,
            'original_name' => $name,
            'stored_path' => $stored,
            'size' => $file->getSize() ?: 0,
            'mime_type' => $file->getClientMimeType(),
            'uploaded_by' => $request->user()->id,
            'approval_status' => Upload::approvalStatusFor($request->user()),
            'language_id' => $language->id,
            'language_label' => $language->name,
            'language_staff_set' => true,
        ]);
        $rows = [['role' => 'hq_admin', 'mode' => 'always']];
        foreach (array_keys(AccessForm::levels()) as $role) {
            $rows[] = ['role' => $role, 'mode' => 'always'];
        }
        $upload->permissions()->createMany($rows);
    }

    private function language(Language $language): Language
    {
        abort_unless($language->site_id === CurrentSite::id(), 404);

        return $language;
    }

    private function slug(int $siteId, string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'language';
        }
        $slug = $base;
        $n = 2;
        while (Language::query()->where('site_id', $siteId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n;
            $n++;
        }

        return $slug;
    }
}
