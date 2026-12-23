<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::resource('personas', PersonaController::class)->except(['show']);
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/chat/sessions', [ChatController::class, 'storeSession'])->name('chat.sessions.store');
    Route::delete('/chat/sessions/{chatSession}', [ChatController::class, 'destroySession'])->name('chat.sessions.destroy');
    Route::post('/chat/sessions/{chatSession}/messages', [ChatController::class, 'storeMessage'])->name('chat.messages.store');
});

require __DIR__.'/auth.php';
