<?php

use App\Http\Controllers\ClientController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\JobExpenseController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\SelectOrganisation;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimesheetController;
use App\Http\Controllers\UpdateController;
use App\Http\Controllers\SetupController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/setup', [SetupController::class, 'start'])->name('setup.start');
    Route::post('/setup', [SetupController::class, 'create'])->middleware('throttle:5,1')->name('setup.create');

});

Route::get('/wallboard/{organisation}', [\App\Http\Controllers\WallboardController::class, 'show'])->whereNumber('organisation')->name('wallboard.public');
Route::post('/wallboard/{organisation}', [\App\Http\Controllers\WallboardController::class, 'unlock'])->whereNumber('organisation')
    ->middleware('throttle:10,1')->name('wallboard.unlock');

Route::middleware(['auth', SelectOrganisation::class, \App\Http\Middleware\RequireTwoFactor::class])->group(function () {
    Route::get('/account', [\App\Http\Controllers\AccountController::class, 'index'])->name('account.index');
    Route::put('/account/calendar', [\App\Http\Controllers\AccountController::class, 'calendar'])->middleware('throttle:10,1')->name('account.calendar');
    Route::get('/account/security', function (Request $request) {
        return response()->view('security.index', ['passkeys' => $request->user()->passkeys()->latest()->get()])
            ->header('Cache-Control', 'no-store, private');
    })->middleware('password.confirm')->name('account.security');
    Route::get('/organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::post('/organisations', [OrganisationController::class, 'create'])->name('organisations.create');
    Route::put('/organisation/details', [OrganisationController::class, 'details'])->name('organisations.details');
    Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [\App\Http\Controllers\SettingsController::class, 'update'])->name('settings.update');
    Route::post('/organisations/{organisation}/switch', [OrganisationController::class, 'switch'])->name('organisations.switch');
    Route::post('/organisations/memberships/{membership}/accept', [OrganisationController::class, 'accept'])->name('organisations.accept');
    Route::get('/', [JobController::class, 'dashboard'])->name('dashboard');
    Route::get('/dashboard/tv', [JobController::class, 'wallboard'])->name('wallboard');
    Route::prefix('clients')->name('clients.')->controller(ClientController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{client}', 'show')->name('show');
        Route::put('/{client}', 'update')->name('update');
        Route::post('/{client}/contacts', 'saveContact')->name('contacts.store');
        Route::put('/{client}/contacts/{contact}', 'saveContact')->name('contacts.update');
        Route::delete('/{client}/contacts/{contact}', 'deleteContact')->name('contacts.delete');
        Route::post('/{client}/addresses', 'saveAddress')->name('addresses.store');
        Route::put('/{client}/addresses/{address}', 'saveAddress')->name('addresses.update');
        Route::delete('/{client}/addresses/{address}', 'deleteAddress')->name('addresses.delete');
    });
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/create', [JobController::class, 'create'])->name('jobs.create');
    Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->name('jobs.show');
    Route::get('/jobs/{job}/edit', [JobController::class, 'edit'])->name('jobs.edit');
    Route::get('/jobs/{job}/time', [JobController::class, 'time'])->name('jobs.time');
    Route::get('/jobs/{job}/time/export', [JobController::class, 'timeExport'])->name('jobs.time.export');
    Route::get('/jobs/{job}/financials', [JobController::class, 'financials'])->name('jobs.financials');
    Route::put('/jobs/{job}', [JobController::class, 'update'])->name('jobs.update');
    Route::post('/jobs/{job}/updates', [JobController::class, 'postUpdate'])->name('jobs.post-update');

    Route::prefix('/jobs/{job}/expenses')->name('jobs.expenses.')->controller(JobExpenseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{expense}', 'resubmit')->name('resubmit');
        Route::post('/{expense}/review', 'review')->name('review');
        Route::get('/{expense}/receipt', 'receipt')->name('receipt');
    });

    Route::get('/jobs/{job}/invoice', [InvoiceController::class, 'create'])->name('jobs.invoice.create');
    Route::post('/jobs/{job}/invoice', [InvoiceController::class, 'store'])->name('jobs.invoice.store');
    Route::prefix('invoices')->name('invoices.')->controller(InvoiceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/batch', 'batch')->name('batch');
        Route::get('/{invoice}', 'show')->name('show');
        Route::get('/{invoice}/export/{format}', 'export')->whereIn('format', ['csv', 'pdf', 'docx'])->name('export');
        Route::get('/{invoice}/preview', 'preview')->name('preview');
        Route::patch('/{invoice}/tax', 'tax')->name('tax');
        Route::post('/{invoice}/status', 'transition')->name('transition');
        Route::post('/{invoice}/payments', 'addPayment')->name('payments.store');
        Route::delete('/{invoice}/payments/{payment}', 'deletePayment')->name('payments.delete');
    });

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
        Route::put('/review/{sheet}/entries/{entry}', 'adjust')->name('adjust');
        Route::post('/entries', 'save')->name('store');
        Route::put('/entries/{entry}', 'save')->name('update');
        Route::delete('/entries/{entry}', 'delete')->name('delete');
        Route::post('/{sheet}/submit', 'submit')->name('submit');
    });

    Route::get('/document-templates', [DocumentTemplateController::class, 'index'])->name('templates.index');
    Route::prefix('/document-templates/invoice/layout')->name('templates.layout.')->controller(\App\Http\Controllers\InvoiceLayoutController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::post('/', 'update')->name('update');
        Route::post('/preview', 'preview')->name('preview');
        Route::post('/preset', 'preset')->name('preset');
        Route::post('/logo', 'logo')->name('logo');
        Route::delete('/logo', 'removeLogo')->name('logo.remove');
    });
    Route::post('/document-templates/invoice/word', [DocumentTemplateController::class, 'upload'])->name('templates.word.upload');
    Route::get('/document-templates/invoice/word', [DocumentTemplateController::class, 'download'])->name('templates.word.download');
    Route::delete('/document-templates/invoice/word', [DocumentTemplateController::class, 'remove'])->name('templates.word.remove');
    Route::put('/document-templates/{kind}', [DocumentTemplateController::class, 'update'])->name('templates.update');
    Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/starters', 'starters')->name('starters');
        Route::get('/{report}', 'show')->name('show');
        Route::get('/{report}/edit', 'edit')->name('edit');
        Route::put('/{report}', 'update')->name('update');
        Route::delete('/{report}', 'destroy')->name('destroy');
        Route::get('/{report}/export/{format}', 'export')->whereIn('format', ['csv', 'pdf', 'docx'])->name('export');
    });
    Route::get('/leave', [PayrollController::class, 'leave'])->name('leave.index');
    Route::post('/leave', [PayrollController::class, 'requestLeave'])->name('leave.request');
    Route::post('/leave/{leave}/review', [PayrollController::class, 'reviewLeave'])->name('leave.review');
    Route::delete('/leave/{leave}', [PayrollController::class, 'cancelLeave'])->name('leave.cancel');
    Route::prefix('payroll')->name('payroll.')->controller(PayrollController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'create')->name('create');
        Route::get('/{period}', 'show')->name('show');
        Route::get('/{period}/export/{format}', 'export')->whereIn('format', ['csv', 'pdf', 'docx'])->name('export');
        Route::post('/{period}/lock', 'lock')->name('lock');
        Route::post('/{period}/reopen', 'reopen')->name('reopen');
        Route::delete('/{period}', 'destroy')->name('destroy');
        Route::post('/staff/{user}/entitlement', 'entitlement')->name('entitlement');
        Route::post('/staff/{user}/adjust', 'adjust')->name('adjust');
        Route::put('/staff/{user}/pay-details', 'payDetails')->name('pay-details');
    });
    Route::get('/payslips', [PayrollController::class, 'payslips'])->name('payslips.index');
    Route::get('/payslips/{line}', [PayrollController::class, 'payslip'])->name('payslips.show');
    Route::get('/payslips/{line}/pdf', [PayrollController::class, 'payslipPdf'])->name('payslips.pdf');

    Route::prefix('updates')->name('updates.')->controller(UpdateController::class)->middleware('password.confirm')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/check', 'check')->middleware('throttle:update-check')->name('check');
        Route::post('/download', 'download')->middleware('throttle:update-download')->name('download');
        Route::post('/extract', 'extract')->name('extract');
        Route::post('/install', 'install')->name('install');
        Route::post('/cancel', 'cancel')->name('cancel');
    });

    Route::prefix('setup/import/workflowmax')->name('setup.workflowmax.')->controller(\App\Http\Controllers\WorkflowMaxConnectionController::class)->group(function () {
        Route::put('/app', 'credentials')->name('credentials');
        Route::post('/connect', 'connect')->middleware('throttle:10,1')->name('connect');
        Route::get('/callback', 'callback')->middleware('throttle:10,1')->name('callback');
        Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
        Route::delete('/', 'disconnect')->name('disconnect');
    });
    Route::prefix('setup/import/workflowmax')->name('setup.workflowmax.')->controller(\App\Http\Controllers\WorkflowMaxApiImportController::class)->group(function () {
        Route::post('/download', 'download')->middleware('throttle:import-preview')->name('download');
        Route::post('/preview', 'preview')->middleware('throttle:import-preview')->name('preview');
        Route::post('/import', 'import')->middleware('throttle:import-run')->name('import');
    });

    Route::prefix('setup')->name('setup.')->controller(SetupController::class)->group(function () {
        Route::get('/team', 'team')->name('team');
        Route::post('/organisation', 'nameOrganisation')->name('name');
        Route::post('/users', 'addUser')->name('users');
        Route::post('/users/link', 'inviteExisting')->name('invite-existing');
        Route::put('/users/{user}/pay-rate', 'payRate')->name('pay-rate');
        Route::put('/members/{membership}/role', 'memberRole')->name('member-role');
        Route::post('/members/{membership}/suspend', 'suspendMember')->name('member-suspend');
        Route::post('/members/{membership}/reactivate', 'reactivateMember')->name('member-reactivate');
        Route::delete('/members/{membership}', 'cancelInvitation')->name('member-cancel');
        Route::get('/import', 'importPage')->name('import-page');
        Route::post('/import/preview', 'preview')->middleware('throttle:import-preview')->name('preview');
        Route::post('/import', 'import')->middleware('throttle:import-run')->name('import');
        Route::post('/import/reset', 'reset')->middleware('password.confirm')->name('reset');
        Route::put('/import/cutover', 'cutover')->name('cutover');
        Route::get('/import/time', 'timeImportPage')->name('time-import-page');
        Route::post('/import/time/preview', 'timePreview')->middleware('throttle:import-preview')->name('time-preview');
        Route::post('/import/time', 'timeImport')->middleware('throttle:import-run')->name('time-import');
    });

});
