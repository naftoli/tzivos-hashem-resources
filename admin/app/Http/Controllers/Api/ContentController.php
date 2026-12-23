<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentView;
use App\Models\Language;
use App\Models\LoginLog;
use App\Models\PageBlock;
use App\Models\Rally;
use App\Models\Site;
use App\Models\Upload;
use App\Services\FileGrant;
use App\Services\PageFileLinker;
use App\Services\SiteViewerResolver;
use App\Support\ApprovedUploads;
use App\Support\Boxes;
use App\Support\DateCampaignPages;
use App\Support\EmptyCards;
use App\Support\FeatureCounts;
use App\Support\FileOpen;
use App\Support\FileScopes;
use App\Support\SharedPageFiles;
use App\Support\LanguageCatalog;
use App\Support\PageFiles;
use App\Support\PageHeading;
use App\Support\SiteApi;
use App\Support\SiteSearch;
use App\Support\SiteViewer;
use App\Support\StaffPages;
use App\Support\TeacherRallies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Pages, search, and file opens for the public Resources site. */
class ContentController extends Controller
{
    public function __construct(
        private SiteViewerResolver $viewers,
        private PageFileLinker $links,
        private FileGrant $grants,
    ) {}

    public function page(Request $request, string $pageId)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }

        $site = $this->resources();
        $block = PageBlock::query()
            ->where('site_id', $site->id)
            ->where('block_key', $pageId)
            ->orderBy('position')
            ->first();
        $scopes = FileScopes::load($site->id);
        if (! $block || $scopes->partIsRemoved($block->block_key) || ! StaffPages::onSite($site->id, $pageId)) {
            return $this->message('No page with that name.', 404);
        }

        $html = $this->pageHtml($block, $viewer->role, $scopes);
        ContentView::record($viewer, 'page', PageHeading::fromHtml($html, $pageId), $pageId, null, $site->id);

        return response()->json(['id' => $pageId, 'html' => $html]);
    }

    /** Languages that already have translations. English is the default and is not one of these. */
    public function languages(Request $request)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        $site = $this->resources();
        $languages = LanguageCatalog::forPublicSite($site->id);

        return response()->json([
            'languages' => $languages->map(fn (Language $language) => [
                'id' => $language->id,
                'name' => $language->name,
                'rtl' => (bool) $language->rtl,
            ])->values(),
        ]);
    }

    /** Translated words, and the files that belong to this language. Empty translations are left out. */
    public function language(Request $request, Language $language)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        $site = $this->resources();
        if ($language->site_id !== $site->id) {
            return $this->message('No language with that name.', 404);
        }

        return response()->json([
            'id' => $language->id,
            'name' => $language->name,
            'rtl' => (bool) $language->rtl,
            'strings' => LanguageCatalog::strings($language),
            'files' => LanguageCatalog::files($language, $viewer->role),
        ]);
    }

    public function search(Request $request)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }

        $site = $this->resources();
        $results = SiteSearch::results(
            $site,
            (string) $request->query('q', ''),
            $viewer->role,
            ApprovedUploads::forSite($site->id),
        );

        return response()->json(['results' => $results]);
    }

    public function file(Request $request, Upload $upload)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        if ($upload->trashed() || ! $upload->isApproved() || ! $upload->visibleToRole($viewer->role)) {
            return $this->message("You don't have access to this file right now.", 403);
        }

        $download = $request->boolean('download');
        if (! FileOpen::allows($this->links, $upload, $viewer->role, $download)) {
            return $this->message($download ? "You don't have permission to download this file." : "You don't have access to this file right now.", 403);
        }

        ContentView::record($viewer, 'file', $upload->original_name, $upload->page_key, $upload->id, $upload->site_id);

        $view = ! $download && $request->boolean('view');
        if (! $download && ! $view && ! FileOpen::allows($this->links, $upload, $viewer->role, true) && FileOpen::isBar($this->links, $upload)) {
            return $this->message('Open it with View PDF on the site.', 403);
        }

        if ($view) {
            return $this->inlineFile($upload);
        }

        return response()->json(['url' => $this->grants->url($upload, $viewer, 120, $download)]);
    }

    /**
     * May this person view the Hachayol bar PDF at this address (a file on the site, like pdfs/666.pdf)?
     * siteApi.php asks before it sends that file to the site's reader.
     */
    public function bar(Request $request)
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        $href = (string) $request->query('href', '');
        if (! PageFiles::isSitePath($href)) {
            return $this->message('Not a file on the site.', 404);
        }

        $site = $this->resources();
        $refusal = FileOpen::refuseBar($href, $site->id, $viewer->role);
        if ($refusal) {
            return $this->message($refusal['message'], $refusal['status']);
        }
        ContentView::record($viewer, 'file', basename($href), null, null, $site->id);

        return response()->json(['ok' => true]);
    }

    /** This person's own checklist: a teacher, a principal, or Headquarters. Other people's checks are not included. */
    public function rallies(Request $request)
    {
        $viewer = $this->mechanch($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }

        return response()->json(TeacherRallies::listFor($viewer));
    }

    /** English article text stored from the source page. */
    public function rallyArticle(Request $request, string $article)
    {
        $viewer = $this->mechanch($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        $html = TeacherRallies::articleHtml($article);
        if ($html === null) {
            return $this->message('The article could not be found.', 404);
        }

        return response()->json(['html' => $html]);
    }

    /** One stored sicha PDF, for the site's viewer only. */
    public function rallyFile(Request $request, string $file)
    {
        $viewer = $this->mechanch($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        $path = TeacherRallies::pdfPath($file);
        if ($path === null) {
            return $this->message('The file could not be found.', 404);
        }

        return response()->file($path, self::viewHeaders('application/pdf'));
    }

    /** Mark one rally learnt or not learnt for this person only. */
    public function learnt(Request $request, Rally $rally)
    {
        $viewer = $this->mechanch($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }

        $learnt = TeacherRallies::setLearnt($viewer, $rally, $request->boolean('learnt'));

        return response()->json(['learnt' => $learnt]);
    }

    /** Shown in the page, never saved: open inline, keep no copy. */
    public static function viewHeaders(string $type): array
    {
        return [
            'Content-Type' => $type,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    private function pageHtml(PageBlock $block, string $role, FileScopes $scopes): string
    {
        $uploads = ApprovedUploads::forSite($block->site_id);
        $html = Boxes::align($block->html);
        $html = EmptyCards::strip($html);
        $html = PageFiles::apply($html, $block->fileRules()->get(), $role, $scopes, $block->block_key);
        $html = $this->links->rewrite($html, $uploads, $role);
        $html = PageFiles::viewLinks($html, SiteApi::base());
        $html = FeatureCounts::apply($html, $block->site_id, $role, $scopes);
        $html = SharedPageFiles::apply($html, $block->block_key, $this->counterpartHtml($block));
        // a weekly feature this person may not see (Files dashboard): its uploads are not added either
        $part = $scopes->forPart($block->block_key);
        if (! $part || $part->visibleToRole($role)) {
            $html = $this->links->appendForPage($html, $uploads, $role, $block);
        }

        return Boxes::presentFiles($html, $uploads, $role);
    }

    /**
     * HTML of this page and its Date/Campaign counterparts, for shared file cards.
     *
     * @return array<string, string>
     */
    private function counterpartHtml(PageBlock $block): array
    {
        $keys = DateCampaignPages::group($block->block_key);
        if (count($keys) === 1) {
            return [$block->block_key => $block->html];
        }

        return PageBlock::query()
            ->where('site_id', $block->site_id)
            ->whereIn('block_key', $keys)
            ->pluck('html', 'block_key')
            ->all();
    }

    /** The site's PDF reader: the file itself, opened inline and never kept. */
    private function inlineFile(Upload $upload)
    {
        if (! Storage::disk('public')->exists($upload->stored_path)) {
            return $this->message('The file could not be opened.', 404);
        }

        return response()->file(
            Storage::disk('public')->path($upload->stored_path),
            self::viewHeaders($upload->mime_type ?: 'application/pdf'),
        );
    }

    private function mechanch(Request $request): SiteViewer|JsonResponse
    {
        $viewer = $this->viewer($request);
        if ($viewer instanceof JsonResponse) {
            return $viewer;
        }
        if (! TeacherRallies::allows($viewer)) {
            return $this->message('Your level can\'t use the rally checklist.', 403);
        }

        return $viewer;
    }

    private function viewer(Request $request): SiteViewer|JsonResponse
    {
        $viewer = $this->viewers->from($request);
        if ($request->attributes->get('resources_proxy')) {
            $this->logVisit($request, $viewer instanceof SiteViewer ? $viewer : null);
        }
        if (! $viewer) {
            return $this->message('Sign in to read the site.', 401);
        }

        return $viewer;
    }

    /** One row per person per half hour, so opening pages does not fill the log. */
    private function logVisit(Request $request, ?SiteViewer $viewer): void
    {
        if ($viewer) {
            LoginLog::record([
                'name' => $viewer->name,
                'email' => $viewer->email,
                'mashpia_role' => $viewer->mashpiaRole,
                'site_role' => $viewer->role,
                'target' => LoginLog::TARGET_RESOURCES,
                'status' => LoginLog::ALLOWED,
                'reason' => 'Signed in via Mashpia',
            ], true);

            return;
        }

        $email = strtolower(trim((string) $request->header('X-Resources-Email')));
        if ($email === '') {
            return;
        }

        LoginLog::record([
            'name' => $request->header('X-Resources-Name'),
            'email' => $email,
            'mashpia_role' => $request->header('X-Resources-Role'),
            'target' => LoginLog::TARGET_RESOURCES,
            'status' => LoginLog::DENIED,
            'reason' => 'Sign in to read the site.',
        ], true);
    }

    private function resources(): Site
    {
        return Site::where('slug', 'resources')->firstOrFail();
    }

    private function message(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
