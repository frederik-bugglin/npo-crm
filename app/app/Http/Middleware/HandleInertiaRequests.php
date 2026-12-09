<?php

namespace App\Http\Middleware;

use App\Models\Organisation;
use App\Support\PdfTeile;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'verein' => fn () => $request->user() ? Organisation::aktuelle()?->name : null,
            // Currency and number format for amounts on every page, public ones included.
            'region' => fn () => Organisation::region(),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'darf' => [
                    'bearbeiten' => (bool) $request->user()?->darfBearbeiten(),
                    'verwalten' => (bool) $request->user()?->istAdministration(),
                    'sichern' => (bool) $request->user()?->can('sichern'),
                ],
                // Auditors see only the books, until this day.
                'revisionBis' => $request->user()?->istRevision() ? $request->user()->gueltig_bis?->format('d.m.Y') : null,
            ],
            'status' => fn () => $request->session()->get('status'),
            // Letters per collective PDF, derived from the host's memory limit.
            'pdfTeil' => PdfTeile::groesse(),
            'fehler' => fn () => $request->session()->get('fehler'),
        ]);
    }
}
