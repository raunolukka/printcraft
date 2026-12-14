<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('kalkulaator', 'pages::calculator.index')->name('calculator.index');
    Route::livewire('printerid', 'pages::printers.index')->name('printers.index');
    Route::livewire('materjalid', 'pages::materials.index')->name('materials.index');
    Route::livewire('hinnaparameetrid', 'pages::parameters.edit')->name('parameters.edit');
});

require __DIR__.'/settings.php';
