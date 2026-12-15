<?php

namespace App\Models;

use MongoDB\Laravel\Auth\User;

/** Restricted development identity; never an institutional role. */
final class DevelopmentAccount extends User
{
    protected $connection = 'development';

    protected $table = 'development_accounts';

    protected $guarded = ['*'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function getRememberTokenName()
    {
        return '';
    }
}
