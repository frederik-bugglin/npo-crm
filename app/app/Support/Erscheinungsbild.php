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
