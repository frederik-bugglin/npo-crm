<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\StandardVorlagen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A salutation with its address line and letter greetings per language. */
class Anrede extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'anreden';

    protected $fillable = ['schluessel', 'name', 'texte'];

    protected function casts(): array
    {
        return ['texte' => 'array'];
    }

    public const FELDER = ['anschrift', 'sie', 'du'];

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->schluessel ??= Str::limit(Str::slug($a->name, '_'), 30, '').'_'.Str::lower(Str::random(6));
        });
    }

    /**
     * The default salutations, with their wording taken from the language files.
     *
     * @return array<string, array{0: string, 1: array}>
     */
    public static function standard(): array
    {
        $text = fn (string $schluessel, string $sprache) => preg_replace('/:(vorname|nachname|name)\b/', '{$1}', __($schluessel, [], $sprache));
        $texte = fn (?string $fall) => collect(array_keys(StandardVorlagen::SPRACHEN))->mapWithKeys(fn ($s) => [$s => [
            'anschrift' => $fall ? $text("brief.anschrift.{$fall}", $s) : '',
            'sie' => $text('brief.anrede.'.($fall ?? 'person'), $s),
            'du' => $text('brief.anrede_du.'.($fall ?? 'person'), $s),
        ]])->all();

        return ['frau' => ['Frau', $texte('frau')], 'herr' => ['Herr', $texte('herr')], 'divers' => ['Ohne Anrede', $texte(null)]];
    }

    public static function legeStandardAn(Organisation $o): void
    {
        foreach (self::standard() as $schluessel => [$name, $texte]) {
            if (! self::withoutGlobalScopes()->where('organisation_id', $o->id)->where('schluessel', $schluessel)->exists()) {
                // Defaults are not a change anyone made, so they stay out of the audit trail.
                (new self)->forceFill(['organisation_id' => $o->id, 'schluessel' => $schluessel, 'name' => $name, 'texte' => $texte])->saveQuietly();
            }
        }
    }

    /** Key => name for the current organisation. */
    public static function optionen(): array
    {
        return self::orderBy('id')->pluck('name', 'schluessel')->all();
    }

    /** The salutation a contact uses, looked up in the contact's own organisation. */
    public static function fuer(Kontakt $k): ?self
    {
        if (blank($k->anrede)) {
            return null;
        }

        return self::withoutGlobalScopes()
            ->where('organisation_id', $k->organisation_id ?? Organisation::aktuelleId())
            ->where('schluessel', $k->anrede)->first();
    }

    /** One text in one language with the placeholders filled; empty when the organisation left it blank. */
    public function text(string $feld, string $sprache, array $werte = []): string
    {
        $roh = trim((string) ($this->texte[$sprache][$feld] ?? ''));

        return strtr($roh, collect($werte)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => $v])->all());
    }

    public function anzahlVerwendet(): int
    {
        return Kontakt::where('anrede', $this->schluessel)->count();
    }

    public function protokollBezeichnung(): string
    {
        return "Anrede {$this->name}";
    }
}
