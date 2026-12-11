<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'role' => User::ROLE_CLIENT,
            ]);

            $parts = preg_split('/\s+/', trim($input['name']), 2);

            Client::create([
                'user_id' => $user->id,
                'first_name' => $parts[0] ?? $input['name'],
                'last_name' => $parts[1] ?? '',
                'email' => $input['email'],
                'currency' => config('app.currency', 'NGN'),
                'status' => Client::STATUS_ACTIVE,
            ]);

            return $user;
        });
    }
}
