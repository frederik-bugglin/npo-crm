<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\Foto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** A person who signs letters. */
class Unterzeichnende extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'unterzeichnende';

    // At most this many signatures fit side by side under a letter.
    public const MAX_JE_BRIEF = 2;

    protected $fillable = ['name', 'funktion', 'bild', 'foto', 'reihenfolge'];

    public const FOTO_PLAETZE = ['keins' => 'Kein Foto', 'unterschrift' => 'Bei der Unterschrift', 'rand' => 'Am rechten Rand neben dem Text'];

    /** @var array<string, string> round photos already prepared in this request, by file path */
    private static array $runde = [];

    public function protokollBezeichnung(): string
    {
        return $this->name;
    }

    /** Signature image as data URI for the PDF renderer, or null. */
    public function bildDataUri(): ?string
    {
        if (! $this->bild || ! Storage::disk('local')->exists($this->bild)) {
            return null;
        }
        $typ = str_ends_with(strtolower($this->bild), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$typ};base64,".base64_encode((string) Storage::disk('local')->get($this->bild));
    }

    /** Portrait as data URI: round for next to the signature, square for the margin. */
    public function fotoDataUri(bool $rund = false): ?string
    {
        if (! $this->foto || ! Storage::disk('local')->exists($this->foto)) {
            return null;
        }
        $jpeg = (string) Storage::disk('local')->get($this->foto);
        if (! $rund) {
            return 'data:image/jpeg;base64,'.base64_encode($jpeg);
        }
        self::$runde[$this->foto] ??= base64_encode(Foto::rund($jpeg));

        return 'data:image/png;base64,'.self::$runde[$this->foto];
    }

    /** Kinds of letter that take their signers and photo place from another until set themselves. */
    public const ERBT_VON = ['mahnung_2' => 'mahnung', 'dankesbrief_haushalt' => 'dankesbrief'];

    public static function fotoPlatz(string $art, ?Organisation $o = null): string
    {
        $o ??= Organisation::aktuelle();
        $platz = $o->foto_platz[$art] ?? $o->foto_platz[self::ERBT_VON[$art] ?? ''] ?? 'keins';

        return isset(self::FOTO_PLAETZE[$platz]) ? $platz : 'keins';
    }

    /**
     * Signers for one kind of letter: the chosen ones, or the first person if nothing was chosen.
     *
     * @return Collection<int, self>
     */
    public static function fuer(string $art, ?Organisation $o = null): Collection
    {
        $o ??= Organisation::aktuelle();
        $alle = self::orderBy('reihenfolge')->orderBy('id')->get();
        $gewaehlt = $o->unterschriften[$art] ?? $o->unterschriften[self::ERBT_VON[$art] ?? ''] ?? null;
        if ($gewaehlt === null) {
            return $alle->take(1);
        }

        return $alle->whereIn('id', $gewaehlt)->take(self::MAX_JE_BRIEF)->values();
    }

    /** @param  Collection<int, self>  $personen */
    public static function fuerBrief(Collection $personen, string $fotoPlatz = 'keins'): array
    {
        return $personen->map(fn (self $u) => [
            'name' => $u->name,
            'funktion' => $u->funktion,
            'bild' => $u->bildDataUri(),
            'foto' => $fotoPlatz === 'keins' ? null : $u->fotoDataUri($fotoPlatz === 'unterschrift'),
        ])->all();
    }
}
