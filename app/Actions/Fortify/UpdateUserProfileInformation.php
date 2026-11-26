<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function update(User $user, array $input): void
    {
        $emailChanged = mb_strtolower((string) ($input['email'] ?? '')) !== mb_strtolower($user->email);
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            // The email address is the sign-in name and the reset destination, so changing it needs the password.
            'current_password' => $emailChanged ? ['required', 'string', 'current_password:web'] : ['nullable'],
        ], ['current_password.current_password' => 'The current password is incorrect.'])->validateWithBag('updateProfileInformation');

        $user->forceFill(['name' => $input['name'], 'email' => $input['email']])->save();
    }
}
