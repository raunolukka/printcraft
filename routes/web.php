<?php

use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\ModelFileController;
use App\Http\Controllers\QuotePdfController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// Avalik: kliendi seinatähtede päring (Facebooki ja Instagrami lingist)
Route::livewire('seinatahed/tellimus', 'pages::public.wall-letters')->name('public.wall-letters');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    Route::livewire('tellimused', 'pages::orders.index')->name('orders.index');
    Route::livewire('tellimused/{order}', 'pages::orders.show')->name('orders.show');
    Route::get('pakkumised/{quote}/pdf', QuotePdfController::class)->name('quotes.pdf');
    Route::get('tellimused/{order}/saateleht', DeliveryNoteController::class)->name('orders.delivery-note');
    Route::get('mudelid/{token}/{file}', ModelFileController::class)->name('models.file');
    Route::livewire('kliendid', 'pages::customers.index')->name('customers.index');
    Route::livewire('kalkulaator', 'pages::calculator.index')->name('calculator.index');
    Route::livewire('seinatahed', 'pages::wall-letters.index')->name('wall-letters.index');
    Route::livewire('printerid', 'pages::printers.index')->name('printers.index');
    Route::livewire('ladu', 'pages::materials.index')->name('materials.index');
    Route::redirect('materjalid', '/ladu');
    Route::livewire('hinnaparameetrid', 'pages::parameters.edit')->name('parameters.edit');
});

require __DIR__.'/settings.php';
