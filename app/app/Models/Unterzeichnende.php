<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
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

    protected $fillable = ['name', 'funktion', 'bild', 'reihenfolge'];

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

    /**
     * Signers for one kind of letter: the chosen ones, or the first person if nothing was chosen.
     *
     * @return Collection<int, self>
     */
    public static function fuer(string $art, ?Organisation $o = null): Collection
    {
        $o ??= Organisation::aktuelle();
        $alle = self::orderBy('reihenfolge')->orderBy('id')->get();
        $gewaehlt = $o->unterschriften[$art] ?? null;
        if ($gewaehlt === null) {
            return $alle->take(1);
        }

        return $alle->whereIn('id', $gewaehlt)->take(self::MAX_JE_BRIEF)->values();
    }

    /** @param  Collection<int, self>  $personen */
    public static function fuerBrief(Collection $personen): array
    {
        return $personen->map(fn (self $u) => ['name' => $u->name, 'funktion' => $u->funktion, 'bild' => $u->bildDataUri()])->all();
    }
}
