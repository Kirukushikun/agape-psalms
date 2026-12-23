<?php

use App\Http\Controllers\LiveController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\SongEditorController;
use App\Http\Controllers\SplitterController;
use App\Http\Controllers\StemController;
use App\Http\Middleware\IsolateForSplitting;
use App\Livewire\Auth\AcceptInvite;
use App\Livewire\Auth\SignIn;
use App\Livewire\Library\Index;
use App\Livewire\Songs\Create;
use App\Livewire\Songs\Show;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Scaffold routes (Stage 2: pure UI, sample data, no auth)
|--------------------------------------------------------------------------
| Every screen in "Agape Psalms UI v2.html" has a route here (docs/ui-scaffold-checklist.md).
| The mockup's screen switcher and demo PIN are mockup-only and are not ported.
*/

// The public home page: what the app does, with the install button. Guests opening / land here.
Route::view('/welcome', 'welcome')->name('welcome');

// 00 / 00b: sign in and invite (no tab bar). Signed-in people are sent to the library.
Route::get('/sign-in', SignIn::class)->middleware('guest')->name('sign-in');
Route::get('/invite/{token}', AcceptInvite::class)->name('invite');

Route::middleware(['auth', 'active'])->group(function () {

    // 01 Library
    Route::get('/', Index::class)->name('library');

    // 02 / 02b / 03 Songs
    Route::get('/songs/new', Create::class)->middleware('can:edit-songs')->name('songs.new');
    Route::get('/songs/{song}', Show::class)->name('songs.show');
    Route::get('/songs/{song}/export', [SongEditorController::class, 'export'])->name('songs.export');
    Route::get('/songs/{song}/edit', [SongEditorController::class, 'edit'])->middleware('can:edit-songs')->name('songs.edit');
    Route::put('/songs/{song}/chart', [SongEditorController::class, 'update'])->middleware('can:edit-songs')->name('songs.chart.update');

    // 04 / 04b Setlists
    Route::get('/setlists', App\Livewire\Setlists\Index::class)->name('setlists');
    Route::get('/setlists/{setlist}/{position}', App\Livewire\Setlists\Show::class)->whereNumber(['setlist', 'position'])->name('setlists.show');

    // The backup file (admins)
    Route::get('/backup/download', [App\Http\Controllers\BackupController::class, 'download'])->name('backup.download');
    Route::get('/backup/download-with-tracks', [App\Http\Controllers\BackupController::class, 'downloadWithTracks'])->name('backup.download.tracks');

    // What changed since a page was drawn (phones that missed the live notice ask here)
    Route::get('/changes', App\Http\Controllers\ChangesController::class)->name('changes');

    Route::get('/offline/everything.json', [OfflineController::class, 'everything'])->name('offline.everything');
    Route::get('/setlists/{setlist}/offline.json', [OfflineController::class, 'setlist'])->whereNumber('setlist')->name('setlists.offline');

    // 05 / 06 Tracks
    Route::get('/tracks', App\Livewire\Tracks\Index::class)->middleware(IsolateForSplitting::class)->name('tracks');
    Route::get('/tracks/new', App\Livewire\Tracks\Index::class)->middleware(IsolateForSplitting::class)->defaults('new', true)->name('tracks.new');

    Route::get('/tracks/{songRequest}/stems/{stem}', [StemController::class, 'show'])->whereNumber('songRequest')->name('tracks.stem');

    // The splitting PC (Admins only)
    Route::middleware('can:split-songs')->prefix('/tracks/splitter')->name('splitter.')->group(function () {
        Route::post('/claim', [SplitterController::class, 'claim'])->name('claim');
        Route::get('/{songRequest}/audio', [SplitterController::class, 'audio'])->name('audio');
        Route::post('/{songRequest}/youtube', [SplitterController::class, 'youtube'])->middleware('throttle:12,1')->name('youtube');
        Route::post('/{songRequest}/heartbeat', [SplitterController::class, 'heartbeat'])->name('heartbeat');
        Route::put('/{songRequest}/stems/{stem}', [SplitterController::class, 'stem'])->name('stem');
        Route::put('/{songRequest}/analysis', [SplitterController::class, 'analysis'])->name('analysis');
        Route::post('/{songRequest}/complete', [SplitterController::class, 'complete'])->name('complete');
        Route::post('/{songRequest}/fail', [SplitterController::class, 'fail'])->name('fail');
        Route::post('/{songRequest}/release', [SplitterController::class, 'release'])->name('release');
    });

    // 07 Practice
    Route::get('/tracks/{songRequest}/practice', [PracticeController::class, 'show'])->whereNumber('songRequest')->name('practice');
    Route::put('/tracks/{songRequest}/practice', [PracticeController::class, 'save'])->whereNumber('songRequest')->middleware('can:manage-tracks')->name('practice.save');

    // 08 / 09 Live: /live sends each person to the right door (operator and follower are separate on purpose)
    Route::get('/live', [LiveController::class, 'enter'])->name('live');
    Route::get('/live/state', [LiveController::class, 'state'])->name('live.state');
    Route::get('/live/operator', [LiveController::class, 'operator'])->name('live.operator');
    Route::get('/live/follower', [LiveController::class, 'follower'])->name('live.follower');
    Route::post('/live/start', [LiveController::class, 'start'])->name('live.start');

    // Auxiliary (Step 13)
    Route::get('/settings', App\Livewire\Settings\Index::class)->name('settings');
    Route::get('/people', App\Livewire\People\Index::class)->middleware('can:manage-people')->name('people');

});

// Scaffold-only: the shared component gallery (Step 1). Never exposed in production.
if (! app()->isProduction()) {
    Route::view('/scaffold/components', 'scaffold.components')->name('scaffold.components');
}
