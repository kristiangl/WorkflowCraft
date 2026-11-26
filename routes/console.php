<?php

use App\Models\User;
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

    $admin = new User($data->validated());
    $admin->role = 'admin';
    $admin->save();
    $this->info('Administrator created.');

    return 0;
})->purpose('Create a WorkflowCraft administrator');
