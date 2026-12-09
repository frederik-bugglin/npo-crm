<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Something noted by hand about a contact: a call, a meeting, a note. */
class Verlaufseintrag extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'verlaufseintraege';

    public const ARTEN = ['telefonat' => 'Telefonat', 'treffen' => 'Treffen', 'notiz' => 'Notiz', 'anderes' => 'Anderes'];

    protected $fillable = ['kontakt_id', 'datum', 'art', 'text', 'anhang_name', 'anhang_pfad', 'anhang_mime', 'anhang_bytes', 'anhang_sha256', 'erfasst_von'];

    protected $protokollOhne = ['anhang_pfad'];

    protected function casts(): array
    {
        return ['datum' => 'date'];
    }

    public function protokollBezeichnung(): string
    {
        return (self::ARTEN[$this->art] ?? 'Eintrag').' vom '.$this->datum?->format('d.m.Y');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(Kontakt::class);
    }

    public function erfasser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'erfasst_von');
    }

    /** The person who wrote it, or the administration, may change or remove it. */
    public function darfAendern(?User $user): bool
    {
        return $user !== null && $user->darfBearbeiten() && ($user->istAdministration() || $this->erfasst_von === $user->id);
    }

    /** Stores the file and replaces a previous one. Same types and limit as receipts. */
    public function anhangSetzen(UploadedFile $datei): void
    {
        $mime = (string) $datei->getMimeType();
        $endung = Beleg::TYPEN[$mime] ?? throw new \InvalidArgumentException("Dateityp {$mime} ist nicht erlaubt.");
        $alt = $this->anhang_pfad;
        $pfad = $datei->storeAs('verlauf/'.Organisation::aktuelleId(), Str::uuid().'.'.$endung, 'local');

        $this->fill([
            'anhang_name' => Str::limit($datei->getClientOriginalName(), 190, ''),
            'anhang_pfad' => $pfad,
            'anhang_mime' => $mime,
            'anhang_bytes' => (int) $datei->getSize(),
            'anhang_sha256' => hash_file('sha256', Storage::disk('local')->path($pfad)),
        ])->save();

        if ($alt) {
            Storage::disk('local')->delete($alt);
        }
    }

    public function anhangEntfernen(): void
    {
        $alt = $this->anhang_pfad;
        $this->fill(['anhang_name' => null, 'anhang_pfad' => null, 'anhang_mime' => null, 'anhang_bytes' => null, 'anhang_sha256' => null])->save();
        if ($alt) {
            Storage::disk('local')->delete($alt);
        }
    }

    /**
     * Removes the entries of a contact together with their files, without audit entries about their content.
     * For anonymising and final deletion.
     */
    public static function spurlosEntfernen(int $kontaktId): void
    {
        $eintraege = self::where('kontakt_id', $kontaktId)->get(['id', 'anhang_pfad']);
        // Entries removed earlier are gone, but their audit entries still hold the text; the creation
        // entry names the contact (as number or string, as it was logged).
        $ids = $eintraege->pluck('id')->merge(
            Protokoll::where('objekt_typ', 'Verlaufseintrag')->where('aktion', 'erstellt')
                ->whereIn('aenderungen->kontakt_id', [$kontaktId, (string) $kontaktId])->pluck('objekt_id')
        )->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        Storage::disk('local')->delete($eintraege->pluck('anhang_pfad')->filter()->all());
        Protokoll::where('objekt_typ', 'Verlaufseintrag')->whereIn('objekt_id', $ids)->delete();
        self::whereIn('id', $eintraege->pluck('id'))->delete();
    }

    protected static function booted(): void
    {
        static::deleted(function (self $e) {
            if ($e->anhang_pfad) {
                Storage::disk('local')->delete($e->anhang_pfad);
            }
        });
    }
}
