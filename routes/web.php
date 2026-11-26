<?php

use App\Http\Controllers\JobController;
use App\Http\Controllers\TaskController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', function (Request $request) {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials + ['is_active' => true])) {
            return back()->withErrors(['email' => 'The email or password was incorrect.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    })->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/', [JobController::class, 'dashboard'])->name('dashboard');
    Route::get('/dashboard/tv', [JobController::class, 'wallboard'])->name('wallboard');
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/create', [JobController::class, 'create'])->name('jobs.create');
    Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->name('jobs.show');
    Route::get('/jobs/{job}/edit', [JobController::class, 'edit'])->name('jobs.edit');
    Route::put('/jobs/{job}', [JobController::class, 'update'])->name('jobs.update');
    Route::post('/jobs/{job}/updates', [JobController::class, 'postUpdate'])->name('jobs.post-update');

    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks', [TaskController::class, 'save'])->name('tasks.store');
    Route::put('/tasks/{task}', [TaskController::class, 'save'])->name('tasks.update');
    Route::post('/jobs/{job}/tasks', [TaskController::class, 'attach'])->name('jobs.tasks.store');
    Route::put('/jobs/{job}/tasks/{jobTask}', [TaskController::class, 'updateAssignment'])
        ->scopeBindings()->name('jobs.tasks.update');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
