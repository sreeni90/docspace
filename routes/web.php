<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\Docs\ArticleController;
use App\Http\Controllers\Docs\CollectionController;
use App\Http\Controllers\Docs\FeedbackController;
use App\Http\Controllers\Docs\LibraryController;
use App\Http\Controllers\Docs\VersionController;
use App\Http\Controllers\Help\HelpController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

// Help centers. Only published revisions in visible collections and categories are reachable;
// private ones only for signed-in members and readers of the workspace.
Route::prefix('help/{site}')->where(['site' => '[a-z0-9-]+'])->middleware('help.headers')->name('help.')->group(function () {
    Route::get('/', [HelpController::class, 'home'])->name('home');
    Route::get('/search', [HelpController::class, 'search'])->middleware('throttle:help-search')->name('search');
    Route::get('/sitemap.xml', [HelpController::class, 'sitemap'])->name('sitemap');
    Route::get('/sign-in', [HelpController::class, 'signIn'])->name('sign-in');
    Route::get('/switch', [HelpController::class, 'switch'])->name('switch');
    Route::get('/c/{collection}', [HelpController::class, 'collection'])->name('collection');
    Route::get('/a/{slug}', [HelpController::class, 'article'])->name('article');
    Route::post('/a/{slug}/vote', [HelpController::class, 'vote'])->middleware('throttle:help-vote')->name('vote');
});

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');

        // DocSpace: writers are members; managers publish and organize.
        Route::get('/docs', [LibraryController::class, 'index'])->name('docs.library');
        Route::put('/docs/settings', [LibraryController::class, 'settings'])->name('docs.settings');
        Route::get('/docs/feedback', FeedbackController::class)->name('docs.feedback');
        Route::post('/docs/versions', [VersionController::class, 'store'])->name('docs.versions.store');
        Route::put('/docs/versions/{version}', [VersionController::class, 'update'])->whereNumber('version')->name('docs.versions.update');
        Route::delete('/docs/versions/{version}', [VersionController::class, 'destroy'])->whereNumber('version')->name('docs.versions.destroy');
        Route::post('/collections', [CollectionController::class, 'store'])->name('docs.collections.store');
        Route::put('/collections/{collection}', [CollectionController::class, 'update'])->whereNumber('collection')->name('docs.collections.update');
        Route::put('/collections/{collection}/translations', [CollectionController::class, 'translations'])->whereNumber('collection')->name('docs.collections.translations');
        Route::post('/collections/{collection}/archive', [CollectionController::class, 'archive'])->whereNumber('collection')->name('docs.collections.archive');
        Route::post('/collections/{collection}/categories', [CollectionController::class, 'storeCategory'])->whereNumber('collection')->name('docs.categories.store');
        Route::put('/categories/{category}', [CollectionController::class, 'updateCategory'])->whereNumber('category')->name('docs.categories.update');
        Route::post('/articles', [ArticleController::class, 'store'])->name('docs.articles.store');
        Route::prefix('articles/{article}')->whereNumber('article')->name('docs.articles.')->group(function () {
            Route::get('/', [ArticleController::class, 'edit'])->name('edit');
            Route::put('/draft', [ArticleController::class, 'saveDraft'])->name('draft');
            Route::post('/preview', [ArticleController::class, 'preview'])->name('preview');
            Route::post('/publish', [ArticleController::class, 'publish'])->name('publish');
            Route::post('/archive', [ArticleController::class, 'archive'])->name('archive');
            Route::put('/placement', [ArticleController::class, 'place'])->name('place');
            Route::post('/editions', [ArticleController::class, 'startEdition'])->name('editions.store');
            Route::post('/editions/{edition}/unpublish', [ArticleController::class, 'unpublishEdition'])->whereNumber('edition')->name('editions.unpublish');
        });
    });
});
