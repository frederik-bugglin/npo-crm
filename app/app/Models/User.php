<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Rolle;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'organisation_id',
        'rolle',
        'gueltig_bis',
        'einladung_angenommen_am',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'rolle' => Rolle::class,
            'gueltig_bis' => 'date',
            'einladung_angenommen_am' => 'datetime',
            'gesperrt_am' => 'datetime',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function darfBearbeiten(): bool
    {
        return $this->rolle?->darfBearbeiten() ?? false;
    }

    public function istAdministration(): bool
    {
        return $this->rolle === Rolle::Administration;
    }

    public function istRevision(): bool
    {
        return $this->rolle === Rolle::Revision;
    }

    /** The access ends after its last day; ending it early sets that day to yesterday. */
    public function revisionAbgelaufen(): bool
    {
        return $this->istRevision() && ($this->gueltig_bis === null || today()->gt($this->gueltig_bis));
    }

    /** Changes with every new password and every new link or lock, so a link works only once and can be revoked. */
    public function einladungsMarke(): string
    {
        return substr(hash('sha256', $this->password.'|'.$this->einladung_nonce), 0, 16);
    }

    public function neueEinladungsMarke(): void
    {
        $this->forceFill(['einladung_nonce' => Str::random(32)]);
    }

    public function protokollBezeichnung(): string
    {
        return ($this->istRevision() ? 'Revisionszugang ' : 'Zugang ').$this->name;
    }
}
