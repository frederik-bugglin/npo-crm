<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Services\Buchhaltung\Buchhaltung;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A receipt as PDF or picture. The file is never replaced; its fingerprint proves it is unchanged. */
class Beleg extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'belege';

    protected $fillable = ['buchung_id', 'eingangsrechnung_id', 'dateiname', 'pfad', 'mime', 'bytes', 'sha256', 'hochgeladen_von'];

    protected $protokollOhne = ['pfad'];

    /** Adding or removing a receipt changes what a person releases: a release based on the older page must fail. */
    protected $touches = ['eingangsrechnung'];

    /** Allowed types with the extension they are stored under. */
    public const TYPEN = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
    ];

    public const MAX_KB = 10240;

    public function protokollBezeichnung(): string
    {
        return "Beleg {$this->dateiname}";
    }

    public function buchung(): BelongsTo
    {
        return $this->belongsTo(Buchung::class);
    }

    public function eingangsrechnung(): BelongsTo
    {
        return $this->belongsTo(Eingangsrechnung::class);
    }

    public static function ablegen(UploadedFile $datei, ?Buchung $buchung = null, ?Eingangsrechnung $rechnung = null): self
    {
        $mime = (string) $datei->getMimeType();
        $endung = self::TYPEN[$mime] ?? throw new \InvalidArgumentException("Dateityp {$mime} ist nicht erlaubt.");
        $org = Organisation::aktuelleId();
        $pfad = $datei->storeAs("belege/{$org}/".now()->format('Y'), Str::uuid().'.'.$endung, 'local');

        return self::create([
            'buchung_id' => $buchung?->id,
            'eingangsrechnung_id' => $rechnung?->id,
            'dateiname' => Str::limit($datei->getClientOriginalName(), 190, ''),
            'pfad' => $pfad,
            'mime' => $mime,
            'bytes' => (int) $datei->getSize(),
            'sha256' => hash_file('sha256', Storage::disk('local')->path($pfad)),
            'hochgeladen_von' => auth()->id(),
        ]);
    }

    public function unveraendert(): bool
    {
        $disk = Storage::disk('local');

        return $disk->exists($this->pfad) && hash_equals($this->sha256, hash_file('sha256', $disk->path($this->pfad)));
    }

    /** Receipts of a closed year stay; before that a wrong upload may be taken off again. */
    public function entfernbar(): bool
    {
        if ($this->eingangsrechnung) {
            // Once released, the receipt is part of what was approved and stays.
            return $this->eingangsrechnung->status === 'offen' && ! app(Buchhaltung::class)->jahrFuer($this->eingangsrechnung->rechnungsdatum)?->istAbgeschlossen();
        }

        return ! $this->buchung?->geschaeftsjahr?->istAbgeschlossen();
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $b) => Storage::disk('local')->delete($b->pfad));
    }
}
