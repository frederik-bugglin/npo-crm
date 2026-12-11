<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A file that goes out with the invitation, e.g. last year's minutes or the annual accounts. */
class SitzungAnhang extends Model
{
    use GehoertZurOrganisation;

    protected $table = 'sitzung_anhaenge';

    protected $fillable = ['sitzung_id', 'dateiname', 'pfad', 'mime', 'bytes'];

    /** Allowed types with the extension they are stored under. */
    public const TYPEN = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    // Mail servers of common hosters refuse messages above 10 to 20 MB; attachments of one meeting stay below.
    public const MAX_KB_TOTAL = 10240;

    public function sitzung(): BelongsTo
    {
        return $this->belongsTo(Sitzung::class);
    }

    public static function ablegen(UploadedFile $datei, Sitzung $sitzung): self
    {
        $mime = (string) $datei->getMimeType();
        $endung = self::TYPEN[$mime] ?? throw new \InvalidArgumentException("Dateityp {$mime} ist nicht erlaubt.");
        $pfad = $datei->storeAs('sitzungen/'.Organisation::aktuelleId()."/{$sitzung->id}", Str::uuid().'.'.$endung, 'local');

        return self::create([
            'sitzung_id' => $sitzung->id,
            'dateiname' => Str::limit($datei->getClientOriginalName(), 190, ''),
            'pfad' => $pfad,
            'mime' => $mime,
            'bytes' => (int) $datei->getSize(),
        ]);
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $a) => Storage::disk('local')->delete($a->pfad));
    }
}
