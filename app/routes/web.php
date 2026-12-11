<?php

use App\Http\Controllers\AbstimmungController;
use App\Http\Controllers\AbstimmungOeffentlichController;
use App\Http\Controllers\AdresslistenController;
use App\Http\Controllers\AufbewahrungController;
use App\Http\Controllers\BankverbindungController;
use App\Http\Controllers\BeitragController;
use App\Http\Controllers\BelegController;
use App\Http\Controllers\BenutzerController;
use App\Http\Controllers\BerichtController;
use App\Http\Controllers\BescheinigungController;
use App\Http\Controllers\Betrieb\AktualisierungController;
use App\Http\Controllers\Betrieb\SicherungController;
use App\Http\Controllers\BeziehungController;
use App\Http\Controllers\BuchhaltungController;
use App\Http\Controllers\BuchungController;
use App\Http\Controllers\DatenschutzController;
use App\Http\Controllers\DublettenController;
use App\Http\Controllers\EingangsrechnungController;
use App\Http\Controllers\EinzahlungsscheinController;
use App\Http\Controllers\JahreskalenderController;
use App\Http\Controllers\KasseController;
use App\Http\Controllers\KontaktController;
use App\Http\Controllers\KontaktEmailController;
use App\Http\Controllers\KostenstelleController;
use App\Http\Controllers\MitgliedschaftController;
use App\Http\Controllers\MitgliedschaftstypController;
use App\Http\Controllers\OnlineSpendeController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\OrtschaftenController;
use App\Http\Controllers\ProtokollController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\RundschreibenController;
use App\Http\Controllers\SelbstpflegeController;
use App\Http\Controllers\SelbstpflegeOeffentlichController;
use App\Http\Controllers\SignaturController;
use App\Http\Controllers\SitzungController;
use App\Http\Controllers\SitzungProtokollController;
use App\Http\Controllers\SpendeController;
use App\Http\Controllers\SpesenController;
use App\Http\Controllers\SpesenOeffentlichController;
use App\Http\Controllers\StammdatenController;
use App\Http\Controllers\StartseiteController;
use App\Http\Controllers\UmzugController;
use App\Http\Controllers\UnterzeichnendeController;
use App\Http\Controllers\VerdankungController;
use App\Http\Controllers\VerlaufController;
use App\Http\Controllers\VersandController;
use App\Http\Controllers\VorlageController;
use App\Http\Controllers\ZahlungController;
use App\Http\Controllers\ZahlungskontaktController;
use Illuminate\Support\Facades\Route;

// No public start page: the CRM holds personal data, so everything sits behind the login.
Route::redirect('/', '/dashboard')->name('home');

// Members check their details without an account: only with a personal link or letter code.
Route::middleware(['throttle:30,1', 'kein-referer'])->group(function () {
    Route::get('pruefen', [SelbstpflegeOeffentlichController::class, 'code'])->name('selbstpflege.code');
    Route::post('pruefen', [SelbstpflegeOeffentlichController::class, 'codePruefen'])->middleware('throttle:10,1');
    Route::get('p/{token}', [SelbstpflegeOeffentlichController::class, 'show'])->name('selbstpflege.oeffentlich');
    Route::post('p/{token}', [SelbstpflegeOeffentlichController::class, 'speichern']);
});

// Volunteers hand in expenses with a personal link, without an account.
Route::middleware(['throttle:30,1', 'kein-referer'])->group(function () {
    Route::get('s/{token}', [SpesenOeffentlichController::class, 'show'])->name('spesen.oeffentlich');
    Route::post('s/{token}', [SpesenOeffentlichController::class, 'einreichen'])->middleware('throttle:10,1');
});

// Members with a vote take part in an online vote with their personal link.
Route::middleware(['throttle:30,1', 'kein-referer'])->group(function () {
    Route::get('a/{token}', [AbstimmungOeffentlichController::class, 'show'])->name('abstimmungen.oeffentlich');
    Route::post('a/{token}', [AbstimmungOeffentlichController::class, 'abstimmen'])->middleware('throttle:10,1');
});

// Public locality directory (©swisstopo) for postcode autofill, also on the self-service page.
Route::get('ortschaften.json', OrtschaftenController::class)->middleware('throttle:30,1')->name('ortschaften');

// People and auditors accept their invitation with a signed personal link.
Route::middleware(['guest', 'throttle:20,1', 'kein-referer'])->group(function () {
    Route::get('einladung/{user}', [BenutzerController::class, 'einladung'])->name('benutzer.einladung');
    Route::post('einladung/{user}', [BenutzerController::class, 'annehmen'])->middleware('throttle:10,1');
    Route::get('revision/einladung/{user}', [RevisionController::class, 'einladung'])->name('revision.einladung');
    Route::post('revision/einladung/{user}', [RevisionController::class, 'annehmen'])->middleware('throttle:10,1');
});

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', StartseiteController::class)->name('dashboard');

    Route::get('kontakte', [KontaktController::class, 'index'])->name('kontakte.index');
    Route::get('kontakte/suche', [KontaktController::class, 'suche'])->name('kontakte.suche');

    Route::middleware('can:bearbeiten')->group(function () {
        Route::get('adresslisten', [AdresslistenController::class, 'index'])->name('adresslisten.index');
        Route::get('adresslisten/adressen.csv', [AdresslistenController::class, 'csv'])->name('adresslisten.csv');
        Route::get('adresslisten/etiketten.pdf', [AdresslistenController::class, 'etiketten'])->name('adresslisten.etiketten');
        Route::get('kontakte/create', [KontaktController::class, 'create'])->name('kontakte.create');
        Route::post('kontakte', [KontaktController::class, 'store'])->name('kontakte.store');
        Route::put('kontakte/{kontakt}', [KontaktController::class, 'update'])->name('kontakte.update');
        Route::delete('kontakte/{kontakt}', [KontaktController::class, 'destroy'])->name('kontakte.destroy');
        Route::get('kontakte/{kontakt}/auskunft.csv', [DatenschutzController::class, 'auskunftCsv'])->name('kontakte.auskunft.csv');
        Route::get('kontakte/{kontakt}/auskunft.pdf', [DatenschutzController::class, 'auskunftPdf'])->name('kontakte.auskunft.pdf');

        Route::post('kontakte/{kontakt}/mitgliedschaften', [MitgliedschaftController::class, 'store'])->name('mitgliedschaften.store');
        Route::put('mitgliedschaften/{mitgliedschaft}', [MitgliedschaftController::class, 'update'])->name('mitgliedschaften.update');
        Route::delete('mitgliedschaften/{mitgliedschaft}', [MitgliedschaftController::class, 'destroy'])->name('mitgliedschaften.destroy');
        Route::post('kontakte/{kontakt}/bankverbindungen', [BankverbindungController::class, 'store'])->name('bankverbindungen.store');
        Route::delete('bankverbindungen/{bankverbindung}', [BankverbindungController::class, 'destroy'])->name('bankverbindungen.destroy');
        Route::post('kontakte/{kontakt}/emails', [KontaktEmailController::class, 'store'])->name('kontakt-emails.store');
        Route::delete('kontakt-emails/{kontaktEmail}', [KontaktEmailController::class, 'destroy'])->name('kontakt-emails.destroy');
        Route::post('kontakte/{kontakt}/beziehungen', [BeziehungController::class, 'store'])->name('beziehungen.store');
        Route::delete('beziehungen/{beziehung}', [BeziehungController::class, 'destroy'])->name('beziehungen.destroy');
        Route::post('kontakte/{kontakt}/verlauf', [VerlaufController::class, 'store'])->name('verlauf.store');
        Route::put('verlauf/{verlaufseintrag}', [VerlaufController::class, 'update'])->name('verlauf.update');
        Route::delete('verlauf/{verlaufseintrag}', [VerlaufController::class, 'destroy'])->name('verlauf.destroy');

        Route::post('kontakte/{kontakt}/spenden', [SpendeController::class, 'store'])->name('spenden.store');
        Route::put('spenden/{spende}', [SpendeController::class, 'update'])->name('spenden.update');
        Route::delete('spenden/{spende}', [SpendeController::class, 'destroy'])->name('spenden.destroy');
        Route::put('spenden/{spende}/kostenstelle', [SpendeController::class, 'kostenstelle'])->name('spenden.kostenstelle');

        Route::get('zahlungen', [ZahlungController::class, 'index'])->name('zahlungen.index');
        Route::post('zahlungen/import', [ZahlungController::class, 'import'])->name('zahlungen.import');
        Route::get('zahlungen/{buchung}', [ZahlungController::class, 'show'])->name('zahlungen.show');
        Route::post('zahlungen/{buchung}/bestaetigen', [ZahlungController::class, 'bestaetigen'])->name('zahlungen.bestaetigen');
        Route::post('zahlungen/{buchung}/ignorieren', [ZahlungController::class, 'ignorieren'])->name('zahlungen.ignorieren');
        Route::post('zahlungen/{buchung}/aufheben', [ZahlungController::class, 'aufheben'])->name('zahlungen.aufheben');
        Route::post('zahlungen/{buchung}/rueckbuchen', [ZahlungController::class, 'rueckbuchen'])->name('zahlungen.rueckbuchen');
        Route::post('zahlungen/{buchung}/kontakt', ZahlungskontaktController::class)->name('zahlungen.kontakt');
        Route::post('zahlungen/{buchung}/sammelgutschrift', [ZahlungController::class, 'sammelgutschrift'])->name('zahlungen.sammelgutschrift');
        Route::get('online-spenden', [OnlineSpendeController::class, 'index'])->name('online.index');
        Route::post('online-spenden/import', [OnlineSpendeController::class, 'import'])->name('online.import');
        Route::post('online-spenden/neue-anlegen', [OnlineSpendeController::class, 'alleNeuenAnlegen'])->name('online.neue');
        Route::get('online-spenden/{spende}', [OnlineSpendeController::class, 'show'])->name('online.show');
        Route::post('online-spenden/{spende}/bestaetigen', [OnlineSpendeController::class, 'bestaetigen'])->name('online.bestaetigen');
        Route::post('online-spenden/{spende}/kontakt', [OnlineSpendeController::class, 'kontaktAnlegen'])->name('online.kontakt');
        Route::post('online-spenden/{spende}/ignorieren', [OnlineSpendeController::class, 'ignorieren'])->name('online.ignorieren');
        Route::post('jahreskalender/{schritt}/erledigt', [StartseiteController::class, 'markieren'])->name('jahreskalender.erledigt');
        Route::get('kontakte/{kontakt}/offene-beitraege', [ZahlungController::class, 'offeneBeitraege'])->name('kontakte.offene-beitraege');

        Route::get('beitraege', [BeitragController::class, 'index'])->name('beitraege.index');
        Route::get('beitraege/lauf', [BeitragController::class, 'lauf'])->name('beitraege.lauf');
        Route::post('beitraege/lauf', [BeitragController::class, 'erstellen'])->name('beitraege.erstellen');
        Route::get('beitraege/pdf', [BeitragController::class, 'pdf'])->name('beitraege.pdf');
        Route::post('beitraege/mahnen', [BeitragController::class, 'mahnen'])->name('beitraege.mahnen');
        Route::get('beitraege/mahnungen-pdf', [BeitragController::class, 'mahnungenPdf'])->name('beitraege.mahnungen-pdf');
        Route::get('beitraege/{rechnung}', [BeitragController::class, 'show'])->name('beitraege.show');
        Route::get('beitraege/{rechnung}/pdf', [BeitragController::class, 'einzelPdf'])->name('beitraege.einzel-pdf');
        Route::post('beitraege/{rechnung}/erlassen', [BeitragController::class, 'erlassen'])->name('beitraege.erlassen');
        Route::post('beitraege/{rechnung}/oeffnen', [BeitragController::class, 'wiederOeffnen'])->name('beitraege.oeffnen');
        Route::post('beitraege/{rechnung}/barzahlung', [BeitragController::class, 'barzahlung'])->name('beitraege.barzahlung');

        Route::post('beitraege/versenden', [VersandController::class, 'beitraegeVersenden'])->name('beitraege.versenden');
        Route::get('bescheinigungen', [BescheinigungController::class, 'index'])->name('bescheinigungen.index');
        Route::post('bescheinigungen/erstellen', [BescheinigungController::class, 'erstellen'])->name('bescheinigungen.erstellen');
        Route::post('bescheinigungen/korrigieren', [BescheinigungController::class, 'korrigieren'])->name('bescheinigungen.korrigieren');
        Route::post('bescheinigungen/widerrufen', [BescheinigungController::class, 'widerrufen'])->name('bescheinigungen.widerrufen');
        Route::get('bescheinigungen/pdf', [BescheinigungController::class, 'pdf'])->name('bescheinigungen.pdf');
        Route::post('bescheinigungen/versenden', [BescheinigungController::class, 'versenden'])->name('bescheinigungen.versenden');
        Route::get('bescheinigungen/{bescheinigung}/pdf', [BescheinigungController::class, 'einzelPdf'])->name('bescheinigungen.einzel-pdf');
        Route::get('verdankungen', [VerdankungController::class, 'index'])->name('verdankungen.index');
        Route::post('verdankungen/versenden', [VerdankungController::class, 'versenden'])->name('verdankungen.versenden');
        Route::post('verdankungen/kein-dank', [VerdankungController::class, 'keinDank'])->name('verdankungen.kein-dank');
        Route::post('verdankungen/{kontakt}/persoenlich', [VerdankungController::class, 'persoenlich'])->name('verdankungen.persoenlich');
        Route::get('verdankungen/{kontakt}/vorschau', [VerdankungController::class, 'vorschau'])->name('verdankungen.vorschau');
        Route::get('selbstpflege', [SelbstpflegeController::class, 'index'])->name('selbstpflege.index');
        Route::post('selbstpflege/starten', [SelbstpflegeController::class, 'starten'])->name('selbstpflege.starten');
        Route::post('selbstpflege/alle-uebernehmen', [SelbstpflegeController::class, 'alleUebernehmen'])->name('selbstpflege.alle');
        Route::post('selbstpflege/{anfrage}/uebernehmen', [SelbstpflegeController::class, 'uebernehmen'])->name('selbstpflege.uebernehmen');
        Route::post('selbstpflege/{anfrage}/ablehnen', [SelbstpflegeController::class, 'ablehnen'])->name('selbstpflege.ablehnen');
        Route::get('selbstpflege/{anfrage}/vorschau', [SelbstpflegeController::class, 'vorschau'])->name('selbstpflege.vorschau');
        Route::get('rundschreiben', [RundschreibenController::class, 'index'])->name('rundschreiben.index');
        Route::get('rundschreiben/neu', [RundschreibenController::class, 'create'])->name('rundschreiben.neu');
        Route::post('rundschreiben', [RundschreibenController::class, 'store'])->name('rundschreiben.speichern');
        Route::get('rundschreiben/{rundschreiben}', [RundschreibenController::class, 'show'])->name('rundschreiben.show');
        Route::put('rundschreiben/{rundschreiben}', [RundschreibenController::class, 'update'])->name('rundschreiben.aktualisieren');
        Route::delete('rundschreiben/{rundschreiben}', [RundschreibenController::class, 'destroy'])->name('rundschreiben.loeschen');
        Route::get('rundschreiben/{rundschreiben}/vorschau', [RundschreibenController::class, 'vorschau'])->name('rundschreiben.vorschau');
        Route::post('rundschreiben/{rundschreiben}/versenden', [RundschreibenController::class, 'versenden'])->name('rundschreiben.versenden');
        Route::get('versand', [VersandController::class, 'index'])->name('versand.index');
        Route::post('versand/senden', [VersandController::class, 'senden'])->name('versand.senden');
        Route::get('versand/druck-pdf', [VersandController::class, 'druckPdf'])->name('versand.druck-pdf');
        Route::post('versand/gedruckt', [VersandController::class, 'gedruckt'])->name('versand.gedruckt');
        Route::get('versand/{sendung}', [VersandController::class, 'show'])->name('versand.show');
        Route::get('versand/{sendung}/pdf', [VersandController::class, 'vorschau'])->name('versand.pdf');
        Route::post('versand/{sendung}/erneut', [VersandController::class, 'erneut'])->name('versand.erneut');
        Route::post('versand/{sendung}/post', [VersandController::class, 'perPost'])->name('versand.post');
        Route::post('versand/{sendung}/ruecklaeufer', [VersandController::class, 'ruecklaeufer'])->name('versand.ruecklaeufer');

        // Update and backup act on the whole installation: only for the administration of a single-organisation installation.
        Route::middleware('can:sichern')->group(function () {
            Route::get('aktualisieren', [AktualisierungController::class, 'show'])->name('aktualisieren.show');
            Route::post('aktualisieren', [AktualisierungController::class, 'start'])->name('aktualisieren.start');
            Route::post('aktualisieren/weiter', [AktualisierungController::class, 'weiter'])->name('aktualisieren.weiter');
        });

        // A backup holds the whole installation, so only the administration of a single-organisation installation may make one.
        Route::middleware('can:sichern')->group(function () {
            Route::get('sicherungen', [SicherungController::class, 'index'])->name('sicherungen.index');
            Route::post('sicherungen', [SicherungController::class, 'store'])->name('sicherungen.store');
            Route::post('sicherungen/{sicherung}/weiter', [SicherungController::class, 'weiter'])->name('sicherungen.weiter');
            Route::get('sicherungen/{sicherung}/download', [SicherungController::class, 'download'])->name('sicherungen.download');
        });

        // Moving in creates many contacts at once, so it is for administrators.
        Route::middleware('can:verwalten')->group(function () {
            Route::get('umzug', [UmzugController::class, 'index'])->name('umzug.index');
            Route::post('umzug', [UmzugController::class, 'hochladen'])->name('umzug.hochladen');
            Route::get('umzug/vorlage/{art}', [UmzugController::class, 'vorlage'])->name('umzug.vorlage');
            Route::get('umzug/{datei}', [UmzugController::class, 'pruefen'])->name('umzug.pruefen');
            Route::post('umzug/{datei}', [UmzugController::class, 'importieren'])->name('umzug.importieren');
            Route::delete('umzug/{datei}', [UmzugController::class, 'verwerfen'])->name('umzug.verwerfen');
        });

        Route::get('dubletten', [DublettenController::class, 'index'])->name('dubletten.index');
        Route::get('kontakte/{kontakt}/zusammenfuehren/{dublette}', [DublettenController::class, 'vergleich'])->name('dubletten.vergleich');
        Route::post('kontakte/{kontakt}/zusammenfuehren/{dublette}', [DublettenController::class, 'zusammenfuehren'])->name('dubletten.zusammenfuehren');
    });
    // Books: everyone signed in reads, cashiers and administrators keep them.
    Route::get('buchhaltung', [BuchhaltungController::class, 'index'])->name('buchhaltung.index');
    Route::get('buchhaltung/konten', [BuchhaltungController::class, 'konten'])->name('buchhaltung.konten');
    Route::get('buchhaltung/journal', [BuchungController::class, 'index'])->name('buchhaltung.journal');
    Route::get('buchhaltung/kostenstellen', [KostenstelleController::class, 'index'])->name('buchhaltung.kostenstellen');
    Route::get('buchhaltung/konten/{konto}/blatt', [BuchungController::class, 'kontoblatt'])->name('buchhaltung.kontoblatt');
    Route::get('buchhaltung/berichte', [BerichtController::class, 'index'])->name('buchhaltung.berichte');
    Route::get('buchhaltung/berichte/pdf', [BerichtController::class, 'pdf'])->name('buchhaltung.berichte.pdf');
    Route::get('buchhaltung/berichte/salden.csv', [BerichtController::class, 'saldenCsv'])->name('buchhaltung.berichte.salden');
    Route::get('buchhaltung/berichte/journal.csv', [BerichtController::class, 'journalCsv'])->name('buchhaltung.berichte.journal');
    Route::get('buchhaltung/belege/{beleg}', [BelegController::class, 'show'])->name('buchhaltung.beleg');
    Route::get('buchhaltung/rechnungen', [EingangsrechnungController::class, 'index'])->name('buchhaltung.rechnungen');
    Route::get('buchhaltung/spenden', [SpendeController::class, 'index'])->name('buchhaltung.spenden');
    Route::get('buchhaltung/kassen', [KasseController::class, 'index'])->name('buchhaltung.kassen');
    Route::get('buchhaltung/kassen/{kasse}', [KasseController::class, 'show'])->name('buchhaltung.kasse');
    Route::get('buchhaltung/zahlungslaeufe/{zahlungslauf}/datei', [EingangsrechnungController::class, 'datei'])->name('buchhaltung.zahlungslauf.datei');
    Route::middleware('can:bearbeiten')->group(function () {
        Route::post('buchhaltung/einrichten', [BuchhaltungController::class, 'einrichten'])->name('buchhaltung.einrichten');
        Route::put('buchhaltung/einstellungen', [BuchhaltungController::class, 'einstellungen'])->name('buchhaltung.einstellungen');
        Route::get('buchhaltung/konten/neu', [BuchhaltungController::class, 'kontoNeu'])->name('buchhaltung.konten.neu');
        Route::post('buchhaltung/konten', [BuchhaltungController::class, 'kontoSpeichern'])->name('buchhaltung.konten.speichern');
        Route::put('buchhaltung/konten/{konto}', [BuchhaltungController::class, 'kontoAktualisieren'])->name('buchhaltung.konten.aktualisieren');
        Route::delete('buchhaltung/konten/{konto}', [BuchhaltungController::class, 'kontoLoeschen'])->name('buchhaltung.konten.loeschen');
        Route::get('buchhaltung/eroeffnung', [BuchhaltungController::class, 'eroeffnung'])->name('buchhaltung.eroeffnung');
        Route::put('buchhaltung/eroeffnung', [BuchhaltungController::class, 'eroeffnungSpeichern'])->name('buchhaltung.eroeffnung.speichern');
        Route::get('buchhaltung/buchen', [BuchungController::class, 'create'])->name('buchhaltung.buchen');
        Route::post('buchhaltung/nachfuehren', [BuchhaltungController::class, 'nachfuehren'])->name('buchhaltung.nachfuehren');
        Route::post('buchhaltung/jahre/{geschaeftsjahr}/abschluss', [BerichtController::class, 'abschliessen'])->name('buchhaltung.abschliessen');
        Route::put('buchhaltung/jahre/{geschaeftsjahr}/texte', [BerichtController::class, 'texte'])->name('buchhaltung.jahre.texte');
        Route::delete('buchhaltung/jahre/{geschaeftsjahr}/abschluss', [BerichtController::class, 'aufheben'])->name('buchhaltung.aufheben');
        Route::get('buchhaltung/kostenstellen/neu', [KostenstelleController::class, 'create'])->name('buchhaltung.kostenstellen.neu');
        Route::post('buchhaltung/kostenstellen', [KostenstelleController::class, 'store'])->name('buchhaltung.kostenstellen.speichern');
        Route::put('buchhaltung/kostenstellen/{kostenstelle}', [KostenstelleController::class, 'update'])->name('buchhaltung.kostenstellen.aktualisieren');
        Route::delete('buchhaltung/kostenstellen/{kostenstelle}', [KostenstelleController::class, 'destroy'])->name('buchhaltung.kostenstellen.loeschen');
        Route::post('buchhaltung/buchungen', [BuchungController::class, 'store'])->name('buchhaltung.buchungen.speichern');
        Route::post('buchhaltung/buchungen/{buchungseintrag}/storno', [BuchungController::class, 'storno'])->name('buchhaltung.storno');
        Route::post('buchhaltung/buchungen/{buchungseintrag}/belege', [BelegController::class, 'store'])->name('buchhaltung.belege.speichern');
        Route::delete('buchhaltung/belege/{beleg}', [BelegController::class, 'destroy'])->name('buchhaltung.belege.entfernen');
        Route::get('buchhaltung/spesen', [SpesenController::class, 'index'])->name('buchhaltung.spesen');
        Route::post('buchhaltung/kassen', [KasseController::class, 'store'])->name('buchhaltung.kassen.store');
        Route::put('buchhaltung/kassen/{kasse}', [KasseController::class, 'update'])->name('buchhaltung.kassen.update');
        Route::post('buchhaltung/kassen/{kasse}/buchungen', [KasseController::class, 'buchen'])->name('buchhaltung.kassen.buchen');
        Route::post('buchhaltung/kassen/{kasse}/kassensturz', [KasseController::class, 'kassensturz'])->name('buchhaltung.kassen.sturz');
        Route::post('buchhaltung/kassen/{kasse}/abschluss', [KasseController::class, 'abschliessen'])->name('buchhaltung.kassen.abschluss');
        Route::delete('buchhaltung/kassen/{kasse}/abschluss', [KasseController::class, 'abschlussAufheben'])->name('buchhaltung.kassen.abschluss.aufheben');
        Route::post('buchhaltung/spesen', [SpesenController::class, 'store'])->name('buchhaltung.spesen.store');
        Route::post('buchhaltung/spesen/{spesenzugang}/link', [SpesenController::class, 'linkNeu'])->name('buchhaltung.spesen.link');
        Route::post('buchhaltung/spesen/{spesenzugang}/beenden', [SpesenController::class, 'beenden'])->name('buchhaltung.spesen.beenden');
        Route::get('buchhaltung/rechnungen/neu', [EingangsrechnungController::class, 'create'])->name('buchhaltung.rechnungen.neu');
        Route::post('buchhaltung/rechnungen/qr', [EingangsrechnungController::class, 'qr'])->name('buchhaltung.rechnungen.qr');
        Route::post('buchhaltung/rechnungen', [EingangsrechnungController::class, 'store'])->name('buchhaltung.rechnungen.speichern');
        Route::put('buchhaltung/rechnungen/{eingangsrechnung}', [EingangsrechnungController::class, 'update'])->name('buchhaltung.rechnungen.aktualisieren');
        Route::post('buchhaltung/rechnungen/{eingangsrechnung}/freigabe', [EingangsrechnungController::class, 'freigeben'])->name('buchhaltung.rechnungen.freigeben');
        Route::delete('buchhaltung/rechnungen/{eingangsrechnung}/freigabe', [EingangsrechnungController::class, 'zuruecknehmen'])->name('buchhaltung.rechnungen.zuruecknehmen');
        Route::post('buchhaltung/rechnungen/zahlen', [EingangsrechnungController::class, 'zahlen'])->name('buchhaltung.rechnungen.zahlen');
        Route::post('buchhaltung/rechnungen/{eingangsrechnung}/nicht-bezahlt', [EingangsrechnungController::class, 'nichtBezahlt'])->name('buchhaltung.rechnungen.nicht-bezahlt');
        Route::post('buchhaltung/rechnungen/{eingangsrechnung}/bezahlt', [EingangsrechnungController::class, 'vonHandBezahlt'])->name('buchhaltung.rechnungen.bezahlt');
        Route::delete('buchhaltung/rechnungen/{eingangsrechnung}/bezahlt', [EingangsrechnungController::class, 'barzahlungAufheben'])->name('buchhaltung.rechnungen.barzahlung-aufheben');
        Route::post('buchhaltung/rechnungen/{eingangsrechnung}/storno', [EingangsrechnungController::class, 'stornieren'])->name('buchhaltung.rechnungen.storno');
    });
    Route::get('buchhaltung/konten/{konto}', [BuchhaltungController::class, 'kontoBearbeiten'])->name('buchhaltung.konten.bearbeiten');
    Route::get('buchhaltung/buchungen/{buchungseintrag}', [BuchungController::class, 'show'])->name('buchhaltung.buchung');
    Route::get('buchhaltung/kostenstellen/{kostenstelle}', [KostenstelleController::class, 'edit'])->name('buchhaltung.kostenstellen.bearbeiten');
    Route::get('buchhaltung/rechnungen/{eingangsrechnung}', [EingangsrechnungController::class, 'show'])->name('buchhaltung.rechnungen.zeigen');

    // Meetings: everyone signed in reads, who keeps the contacts prepares and invites.
    Route::get('sitzungen', [SitzungController::class, 'index'])->name('sitzungen.index');
    Route::middleware('can:bearbeiten')->group(function () {
        Route::get('sitzungen/neu', [SitzungController::class, 'create'])->name('sitzungen.create');
        Route::post('sitzungen', [SitzungController::class, 'store'])->name('sitzungen.store');
        Route::put('sitzungen/{sitzung}', [SitzungController::class, 'update'])->name('sitzungen.update');
        Route::delete('sitzungen/{sitzung}', [SitzungController::class, 'destroy'])->name('sitzungen.destroy');
        Route::post('sitzungen/{sitzung}/anhaenge', [SitzungController::class, 'anhangHochladen'])->name('sitzungen.anhaenge');
        Route::delete('sitzung-anhaenge/{anhang}', [SitzungController::class, 'anhangEntfernen'])->name('sitzungen.anhang.entfernen');
        Route::post('sitzungen/{sitzung}/mitglieder', [SitzungController::class, 'mitgliederHinzufuegen'])->name('sitzungen.mitglieder');
        Route::post('sitzungen/{sitzung}/teilnehmende', [SitzungController::class, 'teilnehmendeHinzufuegen'])->name('sitzungen.teilnehmende');
        Route::delete('sitzung-teilnahmen/{teilnahme}', [SitzungController::class, 'teilnahmeEntfernen'])->name('sitzungen.teilnahme.entfernen');
        Route::get('sitzungen/{sitzung}/vorschau', [SitzungController::class, 'vorschau'])->name('sitzungen.vorschau');
        Route::post('sitzungen/{sitzung}/einladen', [SitzungController::class, 'einladen'])->name('sitzungen.einladen');
        Route::put('sitzung-teilnahmen/{teilnahme}', [SitzungController::class, 'teilnahmeAendern'])->name('sitzungen.teilnahme.aendern');
        Route::get('sitzungen/{sitzung}/abstimmungen/neu', [AbstimmungController::class, 'create'])->name('abstimmungen.create');
        Route::post('sitzungen/{sitzung}/abstimmungen', [AbstimmungController::class, 'store'])->name('abstimmungen.store');
        Route::put('abstimmungen/{abstimmung}', [AbstimmungController::class, 'update'])->name('abstimmungen.update');
        Route::delete('abstimmungen/{abstimmung}', [AbstimmungController::class, 'destroy'])->name('abstimmungen.destroy');
        Route::post('abstimmungen/{abstimmung}/starten', [AbstimmungController::class, 'starten'])->name('abstimmungen.starten');
        Route::post('abstimmungen/{abstimmung}/beenden', [AbstimmungController::class, 'beenden'])->name('abstimmungen.beenden');
        Route::put('sitzungen/{sitzung}/protokoll', [SitzungProtokollController::class, 'kopf'])->name('protokoll.kopf');
        Route::post('sitzungen/{sitzung}/protokoll/eintraege', [SitzungProtokollController::class, 'eintragSpeichern'])->name('protokoll.eintrag');
        Route::delete('sitzung-eintraege/{eintrag}', [SitzungProtokollController::class, 'eintragEntfernen'])->name('protokoll.eintrag.entfernen');
        Route::put('sitzung-eintraege/{eintrag}/erledigt', [SitzungProtokollController::class, 'erledigt'])->name('protokoll.erledigt');
        Route::post('sitzungen/{sitzung}/protokoll/abschliessen', [SitzungProtokollController::class, 'abschliessen'])->name('protokoll.abschliessen');
        Route::delete('sitzungen/{sitzung}/protokoll/abschliessen', [SitzungProtokollController::class, 'oeffnen'])->name('protokoll.oeffnen');
        Route::post('sitzungen/{sitzung}/anwesende', [SitzungController::class, 'anwesendHinzufuegen'])->name('sitzungen.anwesende');
    });
    Route::get('sitzungen/{sitzung}', [SitzungController::class, 'show'])->whereNumber('sitzung')->name('sitzungen.show');
    Route::get('abstimmungen/{abstimmung}', [AbstimmungController::class, 'show'])->name('abstimmungen.show');
    Route::get('sitzungen/{sitzung}/protokoll', [SitzungProtokollController::class, 'show'])->name('protokoll.show');
    Route::get('sitzungen/{sitzung}/protokoll.pdf', [SitzungProtokollController::class, 'pdf'])->name('protokoll.pdf');
    Route::get('pendenzen', [SitzungProtokollController::class, 'pendenzen'])->name('pendenzen.index');
    Route::get('sitzungen/{sitzung}/praesenz', [SitzungController::class, 'praesenz'])->name('sitzungen.praesenz');
    Route::get('sitzung-anhaenge/{anhang}', [SitzungController::class, 'anhang'])->name('sitzungen.anhang');

    // Read-only roles open the same form without saving.
    Route::get('kontakte/{kontakt}/edit', [KontaktController::class, 'edit'])->name('kontakte.edit');
    Route::get('kontakte/{kontakt}/einzahlungsschein', EinzahlungsscheinController::class)->name('kontakte.einzahlungsschein');
    Route::get('verlauf/{verlaufseintrag}/anhang', [VerlaufController::class, 'anhang'])->name('verlauf.anhang');

    Route::middleware('can:verwalten')->group(function () {
        Route::resource('mitgliedschaftstypen', MitgliedschaftstypController::class)
            ->except('show')->parameters(['mitgliedschaftstypen' => 'mitgliedschaftstyp']);
        Route::get('protokoll', [ProtokollController::class, 'index'])->name('protokoll.index');
        Route::get('aufbewahrung', [AufbewahrungController::class, 'index'])->name('aufbewahrung.index');
        Route::delete('aufbewahrung', [AufbewahrungController::class, 'destroy'])->name('aufbewahrung.destroy');

        Route::post('kontakte/{kontakt}/anonymisieren', [DatenschutzController::class, 'anonymisieren'])->name('kontakte.anonymisieren');
        Route::get('jahreskalender', [JahreskalenderController::class, 'index'])->name('jahreskalender.index');
        Route::post('jahreskalender/start', [JahreskalenderController::class, 'start'])->name('jahreskalender.start');
        Route::get('jahreskalender/create', [JahreskalenderController::class, 'create'])->name('jahreskalender.create');
        Route::post('jahreskalender', [JahreskalenderController::class, 'store'])->name('jahreskalender.store');
        Route::get('jahreskalender/{schritt}/edit', [JahreskalenderController::class, 'edit'])->name('jahreskalender.edit');
        Route::put('jahreskalender/{schritt}', [JahreskalenderController::class, 'update'])->name('jahreskalender.update');
        Route::delete('jahreskalender/{schritt}', [JahreskalenderController::class, 'destroy'])->name('jahreskalender.destroy');
        Route::get('stammdaten', [StammdatenController::class, 'index'])->name('stammdaten.index');
        Route::post('stammdaten/kategorien', [StammdatenController::class, 'kategorieStore'])->name('stammdaten.kategorien.store');
        Route::put('stammdaten/kategorien/{kategorie}', [StammdatenController::class, 'kategorieUpdate'])->name('stammdaten.kategorien.update');
        Route::delete('stammdaten/kategorien/{kategorie}', [StammdatenController::class, 'kategorieDestroy'])->name('stammdaten.kategorien.destroy');
        Route::post('stammdaten/beziehungsarten', [StammdatenController::class, 'artStore'])->name('stammdaten.arten.store');
        Route::put('stammdaten/beziehungsarten/{beziehungsart}', [StammdatenController::class, 'artUpdate'])->name('stammdaten.arten.update');
        Route::delete('stammdaten/beziehungsarten/{beziehungsart}', [StammdatenController::class, 'artDestroy'])->name('stammdaten.arten.destroy');
        Route::post('stammdaten/anreden', [StammdatenController::class, 'anredeStore'])->name('stammdaten.anreden.store');
        Route::put('stammdaten/anreden/{anrede}', [StammdatenController::class, 'anredeUpdate'])->name('stammdaten.anreden.update');
        Route::delete('stammdaten/anreden/{anrede}', [StammdatenController::class, 'anredeDestroy'])->name('stammdaten.anreden.destroy');
        Route::get('benutzer', [BenutzerController::class, 'index'])->name('benutzer.index');
        Route::post('benutzer', [BenutzerController::class, 'store'])->name('benutzer.store');
        Route::put('benutzer/{user}', [BenutzerController::class, 'update'])->name('benutzer.update');
        Route::post('benutzer/{user}/sperren', [BenutzerController::class, 'sperren'])->name('benutzer.sperren');
        Route::post('benutzer/{user}/entsperren', [BenutzerController::class, 'entsperren'])->name('benutzer.entsperren');
        Route::post('benutzer/{user}/link', [BenutzerController::class, 'linkNeu'])->name('benutzer.link');
        Route::get('revisionszugang', [RevisionController::class, 'index'])->name('revision.index');
        Route::post('revisionszugang', [RevisionController::class, 'store'])->name('revision.store');
        Route::post('revisionszugang/{user}/link', [RevisionController::class, 'linkNeu'])->name('revision.link');
        Route::post('revisionszugang/{user}/beenden', [RevisionController::class, 'beenden'])->name('revision.beenden');
        Route::get('organisation', [OrganisationController::class, 'edit'])->name('organisation.edit');
        Route::put('organisation', [OrganisationController::class, 'update'])->name('organisation.update');
        Route::post('organisation/erscheinungsbild', [OrganisationController::class, 'design'])->name('organisation.design');
        Route::post('organisation/signatur/erzeugen', [SignaturController::class, 'erzeugen'])->name('signatur.erzeugen');
        Route::post('organisation/signatur/hochladen', [SignaturController::class, 'hochladen'])->name('signatur.hochladen');
        Route::delete('organisation/signatur', [SignaturController::class, 'destroy'])->name('signatur.destroy');
        Route::post('unterzeichnende', [UnterzeichnendeController::class, 'store'])->name('unterzeichnende.store');
        Route::post('unterzeichnende/{unterzeichnende}', [UnterzeichnendeController::class, 'update'])->name('unterzeichnende.update');
        Route::delete('unterzeichnende/{unterzeichnende}', [UnterzeichnendeController::class, 'destroy'])->name('unterzeichnende.destroy');

        Route::get('vorlagen', [VorlageController::class, 'index'])->name('vorlagen.index');
        Route::get('vorlagen/{art}', [VorlageController::class, 'edit'])->name('vorlagen.edit');
        Route::put('vorlagen/{art}', [VorlageController::class, 'update'])->name('vorlagen.update');
        Route::delete('vorlagen/{art}', [VorlageController::class, 'destroy'])->name('vorlagen.destroy');
        Route::post('vorlagen/{art}/vorschau', [VorlageController::class, 'vorschau'])->name('vorlagen.vorschau');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
