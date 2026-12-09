<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * How an organisation's documents look: logo, fonts, accent colour and letter layout.
 * Stored as JSON on the organisation; files live on the private disk under organisation-{id}/.
 * Every value has a sensible default, so documents work before anything is configured.
 */
final class Erscheinungsbild
{
    public const STANDARD = [
        'logo' => null,
        'logo_position' => 'links',
        'logo_breite' => 40,
        'schrift_titel' => null,
        'schrift_text' => null,
        'schrift_text_fett' => null,
        'farbe' => '#1f2937',
        'adressfeld' => 'rechts',
        'rand' => 20,
        'fusszeile' => '',
    ];

    private array $werte;

    public function __construct(array $werte, private ?int $organisationId)
    {
        $this->werte = array_merge(self::STANDARD, array_intersect_key($werte, self::STANDARD));
    }

    public function __get(string $name): mixed
    {
        return $this->werte[$name] ?? null;
    }

    public function alle(): array
    {
        return $this->werte;
    }

    public static function ordner(int $organisationId): string
    {
        return "organisation-{$organisationId}";
    }

    /** Absolute path of a stored file (logo, font), or null if none is set or it went missing. */
    public function datei(string $schluessel): ?string
    {
        $pfad = $this->werte[$schluessel] ?? null;
        if (! $pfad || ! Storage::disk('local')->exists($pfad)) {
            return null;
        }

        return Storage::disk('local')->path($pfad);
    }

    /**
     * The uploaded fonts for the PDF renderer: family name => [regular file, bold file]. A family is named after its
     * files because dompdf caches fonts by family name for the life of the PHP process, across organisations and
     * across uploads; a new file therefore gets a new name.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function schriftfamilien(): array
    {
        $text = $this->datei('schrift_text');
        $titel = $this->datei('schrift_titel');
        $familien = [];
        if ($text) {
            $fett = $this->datei('schrift_text_fett') ?? $text;
            $familien[$this->familienname($text, $fett)] = [$text, $fett];
        }
        if ($titel) {
            $familien[$this->familienname($titel, $titel)] = [$titel, $titel];
        }

        return $familien;
    }

    /** CSS font-family list for body text ("text") or headings ("titel"), ending in Helvetica. */
    public function schrift(string $rolle): string
    {
        $text = $this->datei('schrift_text');
        $titel = $this->datei('schrift_titel');
        $eigene = array_filter([
            $rolle === 'titel' && $titel ? $this->familienname($titel, $titel) : null,
            $text ? $this->familienname($text, $this->datei('schrift_text_fett') ?? $text) : null,
        ]);

        return implode(', ', [...array_map(fn ($f) => "'{$f}'", $eigene), 'Helvetica', 'Arial', 'sans-serif']);
    }

    private function familienname(string $normal, string $fett): string
    {
        $kennung = fn (string $pfad) => $pfad.'@'.filesize($pfad).'@'.filemtime($pfad);

        return 'haus-'.substr(md5($kennung($normal).'|'.$kennung($fett)), 0, 16);
    }

    /** Logo as data URI, so the PDF renderer needs no file access outside its sandbox. */
    public function logoDataUri(): ?string
    {
        $pfad = $this->datei('logo');
        if (! $pfad) {
            return null;
        }
        $typ = str_ends_with(strtolower($pfad), '.png') ? 'image/png' : 'image/jpeg';

        return "data:{$typ};base64,".base64_encode((string) file_get_contents($pfad));
    }
}
