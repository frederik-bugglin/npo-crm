<?php

namespace App\Models;

use App\Models\Concerns\GehoertZurOrganisation;
use App\Models\Concerns\WirdProtokolliert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** A cash box, e.g. the petty cash or the cash box of an event. In the books it is an asset account of its own. */
class Kasse extends Model
{
    use GehoertZurOrganisation, WirdProtokolliert;

    protected $table = 'kassen';

    protected $fillable = ['konto_id', 'name', 'verantwortlich', 'aktiv'];

    protected function casts(): array
    {
        return ['aktiv' => 'boolean'];
    }

    public function konto(): BelongsTo
    {
        return $this->belongsTo(Konto::class);
    }

    /** Opens a cash box with its own account, numbered after the main cash account (1001, 1002, ...). */
    public static function eroeffne(string $name, ?string $verantwortlich = null): self
    {
        return DB::transaction(function () use ($name, $verantwortlich) {
            $nummer = 1001;
            while (Konto::where('nummer', (string) $nummer)->exists()) {
                $nummer++;
            }
            $konto = Konto::create(['nummer' => (string) $nummer, 'name' => $name, 'art' => 'aktiv']);

            return self::create(['konto_id' => $konto->id, 'name' => $name, 'verantwortlich' => $verantwortlich]);
        });
    }

    /** The cash box that holds the cash role, created for books set up before cash boxes existed. */
    public static function haupt(): ?self
    {
        $konto = Konto::mitRolle('kasse');
        if (! $konto) {
            return null;
        }

        return self::firstOrCreate(['konto_id' => $konto->id], ['name' => 'Handkasse']);
    }

    /** The account a cash payment goes to: the chosen cash box, otherwise the main one. */
    public static function kontoFuer(?int $kasseId): ?Konto
    {
        return ($kasseId ? self::find($kasseId)?->konto : null) ?? Konto::mitRolle('kasse');
    }

    /** @return array<string, string> active cash boxes for a select, main one first */
    public static function optionen(): array
    {
        self::haupt();

        return self::where('aktiv', true)->orderBy('id')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
    }

    public function protokollBezeichnung(): string
    {
        return "Kasse {$this->name}";
    }
}
