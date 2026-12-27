<?php

use GeorgeBuilds\Molecule\Tests\Support\Php86Session;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

Php86Session::configure(app(), storage_path('framework/sessions/molecule-workbench.sqlite'));

Route::get('/', fn () => view('workbench::sandbox'));

Livewire::addComponent('molecule-rerenders', viewPath: __DIR__.'/../resources/views/molecule-rerenders.blade.php');
Route::get('/rerenders', fn () => view('workbench::rerenders'));
