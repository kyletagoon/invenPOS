<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    /** Existing first-login policy, shared with the on-screen checklist. */
    public static function initial(): Password
    {
        return Password::min(8)->mixedCase()->numbers()->symbols();
    }
}
