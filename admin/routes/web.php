<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminAccessRequestController;
use App\Http\Controllers\Admin\BiurTefillahController;
use App\Http\Controllers\Admin\ChunkedUploadController;
use App\Http\Controllers\Admin\FileDashboardController;
use App\Http\Controllers\Admin\FileVisibilityController;
use App\Http\Controllers\Admin\HachayolImportController;
use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Admin\LibraryController;
use App\Http\Controllers\Admin\LoginLogController;
use App\Http\Controllers\Admin\MashpiaRoleMapController;
use App\Http\Controllers\Admin\NiggunimController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PageFileController;
use App\Http\Controllers\Admin\RallyController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SiteController;
use App\Http\Controllers\Admin\StatsController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Api\ContentController as ApiContentController;
use App\Http\Controllers\Api\PageController as ApiPageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NoAccessController;
use App\Http\Controllers\PublicFileController;
use App\Http\Middleware\ApiPageAccess;
use App\Services\MashpiaAuthService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
    // Real Mashpia sign-in (MASHPIA_AUTH_MODE=real): the button, and where Mashpia sends people back
    Route::get('/login/mashpia', [LoginController::class, 'mashpiaStart'])->name('login.mashpia');
    Route::get('/login/mashpia/return', [LoginController::class, 'mashpiaReturn'])->name('login.mashpia.return');
    Route::view('/forgot-password', 'auth.forgot-password')->name('password.request');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/no-access', NoAccessController::class)->name('access.denied');

    Route::middleware('admin.site')->group(function () {
        Route::view('/dashboard', 'dashboard')->name('dashboard');

        // The signed-in person's account, password, and request for HQ admin
        Route::get('/account', [AccountController::class, 'show'])->name('account');
        Route::get('/account/password', [AccountController::class, 'editPassword'])->name('account.password');
        Route::post('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
        Route::post('/account/request-admin', [AdminAccessRequestController::class, 'store'])->name('account.request-admin');

        Route::middleware('hq')->group(function () {
            // User roles and the Mashpia role list
            Route::get('/admin/roles', [RoleController::class, 'index'])->name('admin.roles');
            Route::post('/admin/roles', [RoleController::class, 'store'])->name('admin.roles.store');
            Route::put('/admin/roles/{user}', [RoleController::class, 'update'])->name('admin.roles.update');
            Route::post('/admin/roles/{user}/automatic', [RoleController::class, 'reset'])->name('admin.roles.reset');
            Route::put('/admin/roles/{user}/details', [RoleController::class, 'details'])->name('admin.roles.details');
            Route::delete('/admin/roles/{user}', [RoleController::class, 'destroy'])->name('admin.roles.destroy');
            Route::post('/admin/roles/{user}/owner', [RoleController::class, 'setOwner'])->name('admin.roles.owner');
            Route::get('/admin/login-logs', [LoginLogController::class, 'index'])->name('admin.login-logs');
            Route::get('/admin/mashpia-roles', [MashpiaRoleMapController::class, 'index'])->name('admin.mashpia-roles');
            Route::post('/admin/mashpia-roles', [MashpiaRoleMapController::class, 'store'])->name('admin.mashpia-roles.store');
            Route::put('/admin/mashpia-roles/{map}', [MashpiaRoleMapController::class, 'update'])->name('admin.mashpia-roles.update');
            Route::delete('/admin/mashpia-roles/{map}', [MashpiaRoleMapController::class, 'destroy'])->name('admin.mashpia-roles.destroy');
            // Admin requests: the Owner only
            Route::middleware('owner')->group(function () {
                Route::get('/admin/admin-requests', [AdminAccessRequestController::class, 'index'])->name('admin.admin-requests');
                Route::post('/admin/admin-requests/{accessRequest}/approve', [AdminAccessRequestController::class, 'approve'])->name('admin.admin-requests.approve');
                Route::post('/admin/admin-requests/{accessRequest}/decline', [AdminAccessRequestController::class, 'decline'])->name('admin.admin-requests.decline');
            });
            Route::get('/admin/sites', [SiteController::class, 'index'])->name('admin.sites');
            Route::post('/admin/sites', [SiteController::class, 'store'])->name('admin.sites.store');
            Route::get('/admin/sites/{site}/edit', [SiteController::class, 'edit'])->name('admin.sites.edit');
            Route::put('/admin/sites/{site}', [SiteController::class, 'update'])->name('admin.sites.update');
            Route::get('/admin/login-settings', fn () => view('admin.login-settings', ['mode' => app(MashpiaAuthService::class)->mode()]))->name('admin.login-settings');
            // Files: who can see a feature or a week, and the on/off switches
            Route::get('/admin/files', [FileDashboardController::class, 'index'])->name('admin.files');
            Route::put('/admin/files', [FileDashboardController::class, 'update'])->name('admin.files.update');
            Route::delete('/admin/files', [FileDashboardController::class, 'clear'])->name('admin.files.clear');
            Route::post('/admin/files/remove', [FileDashboardController::class, 'remove'])->name('admin.files.remove');
            Route::post('/admin/files/restore', [FileDashboardController::class, 'restore'])->name('admin.files.restore');
            Route::post('/admin/files/delete-files', [FileDashboardController::class, 'deleteFiles'])->name('admin.files.delete-files');
            Route::put('/admin/files/visibility', [FileVisibilityController::class, 'update'])->name('admin.files.visibility.update');
            Route::get('/admin/stats', [StatsController::class, 'index'])->name('admin.stats');
            Route::get('/admin/stats.csv', [StatsController::class, 'csv'])->name('admin.stats.csv');
        });

        // Rally of the Week and its schedule, the rally list, and each teacher's checks
        Route::middleware('role:hq_admin,rally_manager')->group(function () {
            Route::get('/admin/rallies', [RallyController::class, 'index'])->name('admin.rallies');
            Route::get('/admin/rallies/progress', [RallyController::class, 'progress'])->name('admin.rallies.progress');
            Route::get('/admin/rallies/progress/{learner}', [RallyController::class, 'learner'])->whereNumber('learner')->name('admin.rallies.learner');
            Route::delete('/admin/rallies/{rally}', [RallyController::class, 'destroy'])->whereNumber('rally')->name('admin.rallies.destroy');
            Route::post('/admin/rallies/{rally}/current', [RallyController::class, 'current'])->whereNumber('rally')->name('admin.rallies.current');
            Route::post('/admin/rallies/{rally}/restore', [RallyController::class, 'restore'])->whereNumber('rally')->name('admin.rallies.restore');
            Route::put('/admin/rallies/{rally}/schedule', [RallyController::class, 'schedule'])->whereNumber('rally')->name('admin.rallies.schedule');
            Route::delete('/admin/rallies/{rally}/schedule', [RallyController::class, 'unschedule'])->whereNumber('rally')->name('admin.rallies.unschedule');
        });

        Route::middleware('role:hq_admin,hq_staff')->group(function () {
            // One piece of a big file, sent in small pieces so no request goes over the server's upload size limit
            Route::post('/admin/uploads/chunk', [ChunkedUploadController::class, 'store'])->name('admin.uploads.chunk');
            // Languages and the translation sheet
            Route::get('/admin/languages', [LanguageController::class, 'index'])->name('admin.languages');
            Route::post('/admin/languages', [LanguageController::class, 'store'])->name('admin.languages.store');
            Route::put('/admin/languages/google-sheet', [LanguageController::class, 'saveSheetLink'])->name('admin.languages.google');
            Route::post('/admin/languages/google-sheet/sync', [LanguageController::class, 'syncAll'])->name('admin.languages.google.sync');
            Route::get('/admin/languages/google-sheet/download', [LanguageController::class, 'masterSheet'])->name('admin.languages.google.download');
            Route::get('/admin/languages/{language}', [LanguageController::class, 'show'])->name('admin.languages.show');
            Route::post('/admin/languages/{language}/google-sheet', [LanguageController::class, 'syncOne'])->name('admin.languages.google.sync-one');
            Route::get('/admin/languages/{language}/sheet', [LanguageController::class, 'sheet'])->name('admin.languages.sheet');
            Route::post('/admin/languages/{language}', [LanguageController::class, 'upload'])->name('admin.languages.upload');
            Route::put('/admin/languages/{language}/files/{upload}', [LanguageController::class, 'updateFile'])->name('admin.languages.files.update');
            Route::get('/admin/library', [LibraryController::class, 'index'])->name('admin.library');
            Route::post('/admin/library/topics', [LibraryController::class, 'addTopic'])->name('admin.library.topics.add');
            Route::delete('/admin/library/topics', [LibraryController::class, 'removeTopic'])->name('admin.library.topics.remove');
            Route::post('/admin/library/campaigns', [LibraryController::class, 'addCampaign'])->name('admin.library.campaigns.add');
            Route::put('/admin/library/campaigns/demographics', [LibraryController::class, 'updateDemographics'])->name('admin.library.campaigns.demographics');
            Route::delete('/admin/library/campaigns', [LibraryController::class, 'removeCampaign'])->name('admin.library.campaigns.remove');
            Route::post('/admin/library/categories', [LibraryController::class, 'addCategory'])->name('admin.library.categories.add');
            Route::delete('/admin/library/categories', [LibraryController::class, 'removeCategory'])->name('admin.library.categories.remove');
            Route::post('/admin/library/sichos', [LibraryController::class, 'addSicha'])->name('admin.library.sichos.add');
            Route::delete('/admin/library/sichos', [LibraryController::class, 'removeSicha'])->name('admin.library.sichos.remove');
            Route::get('/admin/pages', [PageController::class, 'index'])->name('admin.pages');
            Route::post('/admin/pages', [PageController::class, 'storePage'])->name('admin.pages.store');
            Route::delete('/admin/pages/{page}', [PageController::class, 'destroy'])->name('admin.pages.destroy');
            Route::get('/admin/pages/{page}', [PageController::class, 'show'])->name('admin.pages.show');
            Route::get('/admin/pages/{page}/blocks/{block}', [PageController::class, 'edit'])->name('admin.pages.block');
            Route::put('/admin/pages/{page}/blocks/{block}', [PageController::class, 'update'])->name('admin.pages.block.update');
            Route::put('/admin/pages/{page}/blocks/{block}/text', [PageController::class, 'updateText'])->name('admin.pages.block.text');
            Route::post('/admin/pages/{page}/blocks/{block}/undo', [PageController::class, 'undo'])->name('admin.pages.block.undo');
            Route::post('/admin/pages/{page}/blocks/{block}/rally-boxes', [PageController::class, 'addRallyBox'])->name('admin.pages.block.rally.add');
            Route::delete('/admin/pages/{page}/blocks/{block}/rally-boxes/{n}', [PageController::class, 'deleteRallyBox'])->whereNumber('n')->name('admin.pages.block.rally.delete');
            Route::put('/admin/pages/{page}/blocks/{block}/highlight', [PageController::class, 'saveCallout'])->name('admin.pages.block.callout.save');
            Route::delete('/admin/pages/{page}/blocks/{block}/highlight', [PageController::class, 'removeCallout'])->name('admin.pages.block.callout.remove');
            Route::post('/admin/pages/{page}/blocks/{block}/boxes', [PageController::class, 'addBox'])->name('admin.pages.block.boxes.add');
            Route::post('/admin/pages/{page}/blocks/{block}/boxes/{key}', [PageController::class, 'updateBox'])->where('key', 'box_[a-z0-9]+')->name('admin.pages.block.boxes.update');
            Route::delete('/admin/pages/{page}/blocks/{block}/boxes/{key}', [PageController::class, 'deleteBox'])->where('key', 'box_[a-z0-9]+')->name('admin.pages.block.boxes.delete');
            Route::post('/admin/pages/{page}/blocks/{block}/box-notes', [PageController::class, 'saveBoxNotes'])->name('admin.pages.block.boxes.notes');
            Route::post('/admin/pages/{page}/blocks/{block}/box-files', [PageController::class, 'addBoxFile'])->name('admin.pages.block.boxes.files.add');
            Route::put('/admin/pages/{page}/blocks/{block}/box-files/{upload}', [PageController::class, 'updateBoxFile'])->whereNumber('upload')->name('admin.pages.block.boxes.files.update');
            Route::delete('/admin/pages/{page}/blocks/{block}/box-files/{upload}', [PageController::class, 'removeBoxFile'])->whereNumber('upload')->name('admin.pages.block.boxes.files.remove');
            Route::post('/admin/pages/{page}/blocks/{block}/sections', [PageController::class, 'addSection'])->name('admin.pages.block.sections.add');
            Route::delete('/admin/pages/{page}/blocks/{block}/sections/{id}', [PageController::class, 'removeSection'])->where('id', 'sec_[a-z0-9]+')->name('admin.pages.block.sections.remove');
            Route::post('/admin/pages/{page}/blocks/{block}/categories', [PageController::class, 'addCategory'])->name('admin.pages.block.categories.add');
            Route::delete('/admin/pages/{page}/blocks/{block}/categories', [PageController::class, 'removeCategory'])->name('admin.pages.block.categories.remove');
            Route::get('/admin/search', [PageController::class, 'search'])->name('admin.pages.search');
            Route::get('/admin/pages/{page}/blocks/{block}/files', [PageFileController::class, 'index'])->name('admin.pages.block.files');
            Route::put('/admin/pages/{page}/blocks/{block}/files', [PageFileController::class, 'update'])->name('admin.pages.block.files.update');
            Route::post('/admin/pages/{page}/blocks/{block}/files/remove', [PageFileController::class, 'remove'])->name('admin.pages.block.files.remove');
            Route::delete('/admin/pages/{page}/blocks/{block}/files', [PageFileController::class, 'clear'])->name('admin.pages.block.files.clear');
            Route::post('/admin/pages/{page}/blocks/{block}/files/restore', [PageFileController::class, 'restore'])->name('admin.pages.block.files.restore');
            Route::post('/admin/pages/{page}/blocks/{block}/files', [PageFileController::class, 'store'])->middleware('chunked:files,many')->name('admin.pages.block.files.store');
            Route::post('/admin/pages/{page}/blocks/{block}/files/replace', [PageFileController::class, 'replace'])->middleware(['chunked:pdf', 'chunked:image'])->name('admin.pages.block.files.replace');
            // Niggunim by the Hebrew year of the Hachayol issue
            Route::get('/admin/niggunim', [NiggunimController::class, 'index'])->name('admin.niggunim');
            Route::post('/admin/niggunim/remove', [NiggunimController::class, 'remove'])->name('admin.niggunim.remove');
            Route::post('/admin/niggunim/restore', [NiggunimController::class, 'restore'])->name('admin.niggunim.restore');
            Route::post('/admin/niggunim/replace', [NiggunimController::class, 'replace'])->middleware('chunked:file')->name('admin.niggunim.replace');
            // Mass Upload (its own page). The address stays /admin/hachayols.
            Route::get('/admin/hachayols', [HachayolImportController::class, 'index'])->name('admin.hachayols');
            Route::post('/admin/hachayols/files', [HachayolImportController::class, 'sortFile'])->middleware('chunked:file')->name('admin.hachayols.files.sort');
            Route::post('/admin/hachayols/files/{batch}', [HachayolImportController::class, 'publishFiles'])->name('admin.hachayols.files.publish');
            Route::delete('/admin/hachayols/files/{batch}', [HachayolImportController::class, 'discardFiles'])->name('admin.hachayols.files.discard');
            Route::post('/admin/hachayols', [HachayolImportController::class, 'analyze'])->middleware('chunked:pdf')->name('admin.hachayols.analyze');
            Route::get('/admin/hachayols/{batch}', [HachayolImportController::class, 'preview'])->name('admin.hachayols.preview');
            Route::get('/admin/hachayols/{batch}/{id}/{page}.jpg', [HachayolImportController::class, 'thumb'])->whereNumber('page')->name('admin.hachayols.thumb');
            Route::post('/admin/hachayols/{batch}/publish', [HachayolImportController::class, 'publish'])->name('admin.hachayols.publish');
            Route::delete('/admin/hachayols/{batch}', [HachayolImportController::class, 'discard'])->name('admin.hachayols.discard');
            // Biur Tefillah grade PDFs. The list lives on Site pages › Campaign › cBiurTefillah › Files.
            // This address sends you there. The file, replace, and restore actions stay here.
            Route::get('/admin/biur-tefillah', [BiurTefillahController::class, 'index'])->name('admin.biur-tefillah');
            Route::get('/admin/biur-tefillah/{grade}/file', [BiurTefillahController::class, 'file'])->where('grade', '[A-Za-z0-9]+')->name('admin.biur-tefillah.file');
            Route::post('/admin/biur-tefillah/{grade}', [BiurTefillahController::class, 'update'])->middleware('chunked:pdf')->where('grade', '[A-Za-z0-9]+')->name('admin.biur-tefillah.update');
            Route::post('/admin/biur-tefillah/{grade}/restore', [BiurTefillahController::class, 'restore'])->where('grade', '[A-Za-z0-9]+')->name('admin.biur-tefillah.restore');
        });

        Route::middleware('role:hq_admin,hq_staff,teacher,base')->group(function () {
            Route::get('/admin/site-switcher', [SiteController::class, 'search'])->name('admin.sites.search');
            Route::post('/admin/site-switcher', [SiteController::class, 'switch'])->name('admin.sites.switch');
            Route::get('/admin/uploads', [UploadController::class, 'index'])->name('admin.uploads');
            Route::post('/admin/uploads', [UploadController::class, 'store'])->middleware('chunked:files,many')->name('admin.uploads.store');
            Route::get('/admin/uploads/{upload}/edit', [UploadController::class, 'edit'])->whereNumber('upload')->name('admin.uploads.edit');
            Route::put('/admin/uploads/{upload}', [UploadController::class, 'update'])->whereNumber('upload')->name('admin.uploads.update');
            Route::delete('/admin/uploads/{upload}', [UploadController::class, 'destroy'])->whereNumber('upload')->name('admin.uploads.destroy');
            Route::post('/admin/uploads/{upload}/restore', [UploadController::class, 'restore'])->withTrashed()->whereNumber('upload')->name('admin.uploads.restore');
            Route::post('/admin/uploads/{upload}/approve', [UploadController::class, 'approve'])->whereNumber('upload')->name('admin.uploads.approve');
            Route::post('/admin/uploads/{upload}/reject', [UploadController::class, 'reject'])->whereNumber('upload')->name('admin.uploads.reject');
            Route::get('/admin/uploads/check-url', [UploadController::class, 'checkUrl'])->name('admin.uploads.check-url');
            Route::get('/admin/uploads/hebrew-date', [UploadController::class, 'hebrew'])->name('admin.uploads.hebrew');
            Route::get('/admin/uploads/site', [UploadController::class, 'siteParts'])->name('admin.uploads.site');
            Route::get('/admin/uploads/site/{key}', [UploadController::class, 'sitePart'])->name('admin.uploads.site.part');
        });
    });
});

// Read-only page content in the same shape as the site's src/data/pages/<slug>.json
// Not public: signed-in HQ admin / HQ staff, or the live site's server with RESOURCES_API_TOKEN
Route::middleware(ApiPageAccess::class)->group(function () {
    Route::get('/api/pages/{page}', [ApiPageController::class, 'show'])->name('api.pages.show'); // Resources site (original address)
    Route::get('/api/sites/{site}/pages/{page}', [ApiPageController::class, 'showForSite'])->name('api.sites.pages.show');
    // The public site, through Mashpia's siteApi.php (the token plus who is signed in)
    Route::get('/api/content/pages/{pageId}', [ApiContentController::class, 'page'])->where('pageId', '[^/]+')->name('api.content.page');
    Route::get('/api/content/search', [ApiContentController::class, 'search'])->name('api.content.search');
    Route::get('/api/content/files/{upload}', [ApiContentController::class, 'file'])->whereNumber('upload')->name('api.content.file');
    Route::get('/api/content/bar', [ApiContentController::class, 'bar'])->name('api.content.bar');
    Route::get('/api/content/languages', [ApiContentController::class, 'languages'])->name('api.content.languages');
    Route::get('/api/content/languages/{language}', [ApiContentController::class, 'language'])->whereNumber('language')->name('api.content.language');
    Route::get('/api/content/rallies', [ApiContentController::class, 'rallies'])->name('api.content.rallies');
    Route::get('/api/content/rallies/files/{file}', [ApiContentController::class, 'rallyFile'])->where('file', '[A-Za-z0-9_-]+')->name('api.content.rallies.file');
    Route::get('/api/content/rallies/articles/{article}', [ApiContentController::class, 'rallyArticle'])->where('article', 'sie-\d+|chabad-\d+')->name('api.content.rallies.article');
    Route::post('/api/content/rallies/{rally}/learnt', [ApiContentController::class, 'learnt'])->whereNumber('rally')->name('api.content.rallies.learnt');
});

// Uploaded files, at the address the app gives them (signed in + allowed level + inside its dates)
Route::get('/files/{id}/{name}', [PublicFileController::class, 'file'])->whereNumber('id')->where('name', '.+')->name('files.show');

// The site's own small pictures (badges etc.) that page text points to as /resources/assets/img/...,
// so they show in the editor preview. Exact copies of the live site's files, kept in public/site-preview/img.
Route::get('/resources/assets/img/{file}', [PublicFileController::class, 'sitePicture'])->where('file', '[0-9a-f]{16}\\.(png|jpe?g|gif|svg|webp)')->name('site.picture');

// Older uploads: any path not matched above, e.g. /resources/guides/file.pdf
Route::fallback([PublicFileController::class, 'show']);
