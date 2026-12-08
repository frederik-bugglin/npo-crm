<?php

namespace App\Http\Controllers\Betrieb;

use App\Http\Controllers\Controller;
use App\Support\Installation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * Web installer. Runs without session, cookies or CSRF, because none of these work before the
 * key and the database exist; it is only reachable while the application is not installed.
 */
class InstallationController extends Controller
{
    public function show(Installation $installation)
    {
        abort_unless($installation->moeglich(), 404);

        return $this->formular($installation);
    }

    public function store(Request $request, Installation $installation)
    {
        abort_unless($installation->moeglich(), 404);

        $validator = Validator::make($request->all(), [
            'organisation' => ['required', 'string', 'max:120'],
            'land' => ['required', 'in:CH,DE,AT'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'passwort' => ['required', 'confirmed', Password::min(10)],
            'db' => ['required', 'in:mysql,sqlite'],
            'db_host' => ['required_if:db,mysql', 'nullable', 'string', 'max:190'],
            'db_port' => ['required_if:db,mysql', 'nullable', 'integer', 'between:1,65535'],
            'db_name' => ['required_if:db,mysql', 'nullable', 'string', 'max:64'],
            'db_benutzer' => ['required_if:db,mysql', 'nullable', 'string', 'max:64'],
            'db_passwort' => ['nullable', 'string', 'max:190'],
            'mail_host' => ['nullable', 'string', 'max:190'],
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_benutzer' => ['nullable', 'string', 'max:190'],
            'mail_passwort' => ['nullable', 'string', 'max:190'],
            'mail_absender' => ['nullable', 'email', 'max:190'],
        ], [], [
            'organisation' => 'Name der Organisation', 'name' => 'dein Name', 'email' => 'E-Mail', 'passwort' => 'Passwort',
            'db_host' => 'Datenbank-Server', 'db_port' => 'Port', 'db_name' => 'Datenbank-Name', 'db_benutzer' => 'Datenbank-Benutzer',
            'mail_host' => 'Mail-Server', 'mail_port' => 'Mail-Port', 'mail_absender' => 'Absender-Adresse',
        ]);

        if ($validator->fails()) {
            return $this->formular($installation, $validator->errors(), $request->except(['passwort', 'passwort_confirmation', 'db_passwort', 'mail_passwort']), 422);
        }

        try {
            $ergebnis = $installation->installiere($validator->validated(), $request->root());
        } catch (RuntimeException $e) {
            return $this->formular($installation, new MessageBag(['installation' => $e->getMessage()]), $request->except(['passwort', 'passwort_confirmation', 'db_passwort', 'mail_passwort']), 422);
        }

        return response()->view('installation.fertig', [
            'url' => $request->root(),
            'cronUrl' => $request->root().'/cron/'.$ergebnis['cron_token'],
            'pfad' => base_path(),
        ]);
    }

    private function formular(Installation $installation, ?MessageBag $fehler = null, array $alt = [], int $status = 200)
    {
        return response()->view('installation.formular', [
            'voraussetzungen' => $installation->voraussetzungen(),
            'bereit' => $installation->bereit(),
            'fehler' => $fehler ?? new MessageBag,
            'alt' => $alt + ['land' => 'CH', 'db' => 'mysql', 'db_host' => 'localhost', 'db_port' => '3306'],
        ], $status);
    }
}
