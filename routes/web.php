<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Scaffold routes (Stage 2: pure UI, sample data, no auth)
|--------------------------------------------------------------------------
| Every screen in "Agape Psalms UI v2.html" has a route here. Each returns a
| stub until its checklist step ports it (docs/ui-scaffold-checklist.md).
| The mockup's screen switcher and demo PIN are mockup-only and are not ported.
*/

$stub = fn (string $title, string $screen, string $step, string $note, array $extra = []) => [
    'title' => $title, 'screen' => $screen, 'step' => $step, 'note' => $note, ...$extra,
];

// 00 / 00b: sign in and invite (no tab bar)
Route::view('/sign-in', 'scaffold.stub', $stub('Sign in', '00', 'Step 2', 'Names grid, then the PIN pad.', ['tabs' => false]))->name('sign-in');
Route::view('/invite/{token}', 'scaffold.stub', $stub('Invite', '00b', 'Step 2', 'Make a PIN, confirm it, then "You\'re in".', ['tabs' => false]))->name('invite');

// 01 Library
Route::view('/', 'scaffold.stub', $stub('Library', '01', 'Step 3', 'Songs, A-Z jump and search.', ['active' => 'library']))->name('library');

// 02 / 02b / 03 Songs
Route::view('/songs/{song}', 'scaffold.stub', $stub('Song chart', '02 · 02b', 'Step 4', 'The chart, transpose and capo, leader keys.', ['tabs' => false]))->name('songs.show');
Route::view('/songs/{song}/edit', 'scaffold.stub', $stub('Chart editor', '03', 'Step 5', 'Chords, sections and chord lines.', ['tabs' => false]))->name('songs.edit');

// 04 / 04b Setlists
Route::view('/setlists', 'scaffold.stub', $stub('Setlists', '04', 'Step 6', 'Your team\'s setlists.', ['active' => 'setlists']))->name('setlists');
Route::view('/setlists/{setlist}/{position}', 'scaffold.stub', $stub('Setlist song', '04b', 'Step 7', 'Swipe between songs, add transitions.', ['tabs' => false]))->whereNumber('position')->name('setlists.show');

// 05 / 06 Tracks
Route::view('/tracks', 'scaffold.stub', $stub('Tracks', '05', 'Step 8', 'Split songs and their status.', ['active' => 'tracks']))->name('tracks');
Route::view('/tracks/new', 'scaffold.stub', $stub('New split', '06', 'Step 8', 'Upload a file or request a song. Computer only.', ['tabs' => false]))->name('tracks.new');

// 07 Practice
Route::view('/songs/{song}/practice', 'scaffold.stub', $stub('Practice', '07', 'Steps 9 · 10 · 11', 'Mixer, seek line, metronome, practice lyrics.', ['tabs' => false]))->name('practice');

// 08 / 09 Live (operator and follower are separate doors, so each gets its own lock later)
Route::view('/live/operator', 'scaffold.stub', $stub('Live · operator', '08', 'Step 12', 'Section buttons move the whole team.', ['tabs' => false]))->name('live.operator');
Route::view('/live/follower', 'scaffold.stub', $stub('Live · band member', '09', 'Step 12', 'Follow the operator, leave and rejoin.', ['tabs' => false]))->name('live.follower');

// Auxiliary (Step 13)
Route::view('/settings', 'scaffold.stub', $stub('Settings', '-', 'Step 13', 'Your key and capo defaults, sign out.', ['tabs' => false]))->name('settings');
Route::view('/people', 'scaffold.stub', $stub('People', '-', 'Step 13', 'Invite, roles and PIN resets. Admin only.', ['tabs' => false]))->name('people');

// Scaffold-only: the shared component gallery (Step 1). Never exposed in production.
if (! app()->isProduction()) {
    Route::view('/scaffold/components', 'scaffold.components')->name('scaffold.components');
}
