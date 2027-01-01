<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', fn () => view('installed', ['lazy' => request()->boolean('lazy'), 'private' => false]));
Route::view('/private', 'installed', ['lazy' => false, 'private' => true])->middleware('auth');
Route::get('/login', function () {
    $user = User::query()->firstOrCreate(['email' => 'fixture@example.test'], [
        'name' => 'Fixture', 'password' => Str::random(32),
    ]);
    Auth::login($user);
    session()->put('viewer-access', true);

    return redirect('/private');
})->name('login');
