<?php

namespace App\Actions\Fortify;

use App\Actions\Teams\CreateTeam;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        if (config('belivya.demo.enabled')) {
            throw ValidationException::withMessages([
                'email' => __('Sign-up is closed in the demonstration environment.'),
            ]);
        }

        // LGPD: an account can only be created after accepting the Terms of
        // Use and the Privacy Policy; the accepted versions are recorded.
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => __('You need to accept the Terms of Use and the Privacy Policy to create an account.'),
        ])->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'terms_accepted_at' => now(),
                'terms_version' => config('belivya.legal.terms_version'),
                'privacy_version' => config('belivya.legal.privacy_version'),
            ]);

            $this->createTeam->handle($user, $user->personalTeamName(), isPersonal: true);

            return $user;
        });
    }
}
