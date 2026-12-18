<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use App\Models\Upload;
use App\Support\CurrentSite;
use App\Support\FileLanguage;
use App\Support\GoogleSheet;
use App\Support\SiteStrings;
use App\Support\TranslationSheet;
use App\Support\UploadFiles;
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
        $site = CurrentSite::get();

        return view('admin.languages.index', [
            'languages' => Language::query()->where('site_id', $site->id)->orderBy('name')->get(),
            'googleSheetUrl' => GoogleSheet::storedUrl($site->google_sheet_url),
        ]);
    }

    public function saveSheetLink(Request $request)
    {
        $site = CurrentSite::get();
        $url = trim((string) $request->input('google_sheet_url'));
        if ($url === '') {
            $site->google_sheet_url = null;
            $site->save();

            return redirect()->route('admin.languages')->with('status', 'Removed the Google Sheet link.');
        }
        if (GoogleSheet::spreadsheetId($url) === null) {
            throw ValidationException::withMessages([
                'google_sheet_url' => 'Paste a Google Sheets link, like the one from the address bar.',
            ]);
        }
        $site->google_sheet_url = $url;
        $site->save();

        return redirect()->route('admin.languages')->with('status', 'Saved the Google Sheet link.');
    }

    public function syncAll(Request $request)
    {
        try {
            $report = GoogleSheet::syncAll(CurrentSite::get(), (int) $request->user()->id);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['google_sheet' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.languages')
            ->with('status', $report['summary'])
            ->with('sheet_lines', $report['lines']);
    }

    public function masterSheet()
    {
        try {
            $bytes = GoogleSheet::buildMaster(CurrentSite::id());
        } catch (RuntimeException $e) {
            return redirect()->route('admin.languages')->withErrors(['google_sheet' => $e->getMessage()]);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="languages.xlsx"',
        ]);
    }

    public function store(Request $request)
    {
        $siteId = CurrentSite::id();
        $name = $this->newName($request, $siteId);
        $language = Language::create([
            'site_id' => $siteId,
            'name' => $name,
            'slug' => Language::uniqueSlug($siteId, $name),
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
            'googleSheetUrl' => GoogleSheet::storedUrl(CurrentSite::get()->google_sheet_url),
            'tabHint' => GoogleSheet::hint($language),
        ]);
    }

    public function syncOne(Request $request, Language $language)
    {
        $language = $this->language($language);
        $tab = trim((string) $request->input('google_sheet_tab'));
        if (mb_strlen($tab) > 100) {
            throw ValidationException::withMessages(['google_sheet_tab' => 'Use a shorter tab name.']);
        }
        if ($tab !== '' && preg_match('/[:\\\\\\/?*\\[\\]]/u', $tab)) {
            throw ValidationException::withMessages(['google_sheet_tab' => 'Tab names can\'t include these characters: : \\ / ? * [ ]']);
        }
        $language->google_sheet_tab = $tab === '' ? null : $tab;
        $language->save();

        try {
            $count = GoogleSheet::syncOne($language, (int) $request->user()->id);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['google_sheet' => $e->getMessage()]);
        }
        $word = $count === 1 ? 'translation' : 'translations';

        return redirect()
            ->route('admin.languages.show', $language)
            ->with('status', "Synced {$language->name} from the Google Sheet. {$count} {$word} saved.");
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
        $language->replaceTranslations($rows, (int) $request->user()->id);
    }

    private function keepFile(Request $request, Language $language, UploadedFile $file): void
    {
        UploadFiles::keep($file, 'languages/'.$language->id, [
            'site_id' => $language->site_id,
            'size' => $file->getSize() ?: 0,
            'uploaded_by' => $request->user()->id,
            'approval_status' => Upload::approvalStatusFor($request->user()),
            'language_id' => $language->id,
            'language_label' => $language->name,
            'language_staff_set' => true,
        ], UploadFiles::everyone());
    }

    private function language(Language $language): Language
    {
        abort_unless($language->site_id === CurrentSite::id(), 404);

        return $language;
    }

    private function newName(Request $request, int $siteId): string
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
        $taken = Language::query()->where('site_id', $siteId)->pluck('name')->contains(
            fn ($existing) => mb_strtolower((string) $existing) === mb_strtolower($name)
        );
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'That language is already added.']);
        }

        return $name;
    }
}
