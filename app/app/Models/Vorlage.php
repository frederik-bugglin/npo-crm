<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use App\Support\StandardVorlagen;
use Illuminate\Database\Eloquent\Model;

class Vorlage extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'vorlagen';

    protected $fillable = ['art', 'sprache', 'form', 'betreff', 'text', 'mail_zusatz'];

    public function protokollBezeichnung(): string
    {
        return (StandardVorlagen::ARTEN[$this->art]['titel'] ?? $this->art).' ('.$this->sprache.')';
    }

    /** The organisation's own text, or the built-in default for this type and language. */
    public static function fuer(string $art, string $sprache = 'de', string $form = 'du'): self
    {
        $form = $form === 'sie' ? 'sie' : 'du';
        $eigene = self::where('art', $art)->where('sprache', $sprache)->where('form', $form)->first();
        if ($eigene) {
            return $eigene;
        }
        $standard = StandardVorlagen::text($art, $sprache, $form);

        return new self(['art' => $art, 'sprache' => $sprache, 'form' => $form, 'betreff' => $standard['betreff'], 'text' => $standard['text'], 'mail_zusatz' => $standard['mail_zusatz']]);
    }

    /** Sentence the e-mail adds before the signature, e.g. about the attachment; templates saved before it existed keep the built-in one. */
    public function mailZusatz(): string
    {
        return $this->mail_zusatz ?? StandardVorlagen::text($this->art, $this->sprache ?? 'de', $this->form ?? 'du')['mail_zusatz'];
    }

    /** Replaces {platzhalter} with values; unknown placeholders stay visible so mistakes show in the preview. */
    public static function fuelle(string $text, array $werte): string
    {
        // {unterschrift} came from older default texts; signatures are now placed by the layout.
        $werte += ['unterschrift' => ''];

        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $werte) ? (string) $werte[$m[1]] : $m[0], $text);
    }

    /** Paragraphs separated by blank lines; single line breaks stay line breaks. */
    public static function absaetze(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/', trim($text)))));
    }
}
