<?php

namespace HighEpsilon\Platform\Models;

use Database\Factories\UserFactory;
use HighEpsilon\Platform\Notifications\ResetAccountPassword;
use HighEpsilon\Platform\Notifications\VerifyAccount;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /** App subclasses and the shared model must address the same tokens and notifications. */
    public function getMorphClass()
    {
        return self::class;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'mobile',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_last_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected static function newFactory()
    {
        return \HighEpsilon\Platform\Database\Factories\UserFactory::new();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify((new VerifyAccount)->afterCommit());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new ResetAccountPassword($token))->afterCommit());
    }
}
