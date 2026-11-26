<?php

use App\Http\Controllers\JobController;
use App\Http\Controllers\OrganisationController;
use App\Http\Middleware\SelectOrganisation;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\SetupController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/setup', [SetupController::class, 'start'])->name('setup.start');
    Route::post('/setup', [SetupController::class, 'create'])->middleware('throttle:5,1')->name('setup.create');
    Route::get('/login', function () {
        return User::exists() ? view('login') : redirect()->route('setup.start');
    })->name('login');
    Route::post('/login', function (Request $request) {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials + ['is_active' => true])) {
            return back()->withErrors(['email' => 'The email or password was incorrect.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    })->middleware('throttle:10,1');
});

Route::middleware(['auth', SelectOrganisation::class])->group(function () {
    Route::get('/organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::post('/organisations', [OrganisationController::class, 'create'])->name('organisations.create');
    Route::post('/organisations/{organisation}/switch', [OrganisationController::class, 'switch'])->name('organisations.switch');
    Route::post('/organisations/memberships/{membership}/accept', [OrganisationController::class, 'accept'])->name('organisations.accept');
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

    Route::prefix('timesheets')->name('timesheets.')->controller(TimesheetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/review', 'queue')->name('queue');
        Route::get('/review/{sheet}', 'review')->name('review');
        Route::post('/review/{sheet}', 'decide')->name('decide');
        Route::post('/entries', 'save')->name('store');
        Route::put('/entries/{entry}', 'save')->name('update');
        Route::delete('/entries/{entry}', 'delete')->name('delete');
        Route::post('/{sheet}/submit', 'submit')->name('submit');
    });

    Route::prefix('setup')->name('setup.')->controller(SetupController::class)->group(function () {
        Route::get('/team', 'team')->name('team');
        Route::post('/organisation', 'nameOrganisation')->name('name');
        Route::post('/users', 'addUser')->name('users');
        Route::post('/users/link', 'inviteExisting')->name('invite-existing');
        Route::put('/users/{user}/pay-rate', 'payRate')->name('pay-rate');
        Route::get('/import', 'importPage')->name('import-page');
        Route::post('/import/preview', 'preview')->middleware('throttle:10,1')->name('preview');
        Route::post('/import', 'import')->middleware('throttle:5,1')->name('import');
    });

});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});
