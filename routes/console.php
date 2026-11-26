<?php

use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('workflow:admin {email} {--name=Administrator}', function () {
    $password = $this->secret('Password (at least 12 characters)');
    $data = Validator::make([
        'email' => $this->argument('email'),
        'name' => $this->option('name'),
        'password' => $password,
    ], [
        'email' => 'required|email|max:255|unique:users,email',
        'name' => 'required|string|max:255',
        'password' => 'required|string|min:12|max:72',
    ]);

    if ($data->fails()) {
        foreach ($data->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    DB::transaction(function () use ($data) {
        $admin = new User($data->validated());
        $admin->role = 'admin';
        $admin->is_active = true;
        $admin->save();
        $admin->joinOrganisation(Organisation::DEFAULT_ID, 'admin');
    });
    $this->info('Administrator created.');

    return 0;
})->purpose('Create a WorkflowCraft administrator');

Artisan::command('workflow:password {email}', function () {
    $user = User::whereEmail($this->argument('email'))->first();
    if (! $user) {
        $this->error('No account uses that email.');

        return 1;
    }

    $password = $this->secret('New password (at least 12 characters)');
    $check = Validator::make(['password' => $password], ['password' => 'required|string|min:12|max:72']);
    if ($check->fails()) {
        $this->error($check->errors()->first());

        return 1;
    }

    $user->forceFill(['password' => $password])->save();
    $this->info('Password changed.');

    return 0;
})->purpose('Set a new password for an account when email is not configured');
