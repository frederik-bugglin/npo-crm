<?php

namespace App\Http\Controllers;

use App\Models\Protokoll;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProtokollController extends Controller
{
    public function index(Request $request): Response
    {
        $proSeite = in_array((int) $request->query('pro_seite'), [25, 50, 100], true) ? (int) $request->query('pro_seite') : 25;
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $eintraege = Protokoll::query()
            ->with('user:id,name')
            ->when($request->query('q'), fn ($q, $suche) => $q->where(fn ($w) => $w
                ->where('bezeichnung', 'like', "%{$suche}%")
                ->orWhere('objekt_typ', 'like', "%{$suche}%")))
            ->when($request->query('aktion'), fn ($q, $a) => $q->where('aktion', $a))
            ->orderBy('created_at', $dir)->orderBy('id', $dir)
            ->paginate($proSeite)
            ->withQueryString()
            ->through(fn (Protokoll $p) => [
                'id' => $p->id,
                'zeit' => $p->created_at?->timezone(config('app.timezone'))->format('d.m.Y H:i'),
                'benutzer' => $p->user?->name ?? 'System',
                'aktion' => $p->aktion,
                'objekt' => trim($p->objekt_typ.' '.($p->bezeichnung ?? '#'.$p->objekt_id)),
                'felder' => $p->aenderungen ? implode(', ', array_keys($p->aenderungen)) : '',
            ]);

        return Inertia::render('protokoll/index', [
            'eintraege' => $eintraege,
            'filter' => [
                'q' => $request->query('q', ''),
                'aktion' => $request->query('aktion', ''),
                'sort' => 'zeit',
                'dir' => $dir,
                'pro_seite' => $proSeite,
            ],
        ]);
    }
}
