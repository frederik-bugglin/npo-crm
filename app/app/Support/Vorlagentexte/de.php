<?php

// Built-in letter texts in German. Placeholders in braces, see StandardVorlagen.
return [
    'du' => [
        'beitragsrechnung' => [
            'betreff' => 'Mitgliederbeitrag {jahr}',
            'text' => '{anrede_du}

Herzlichen Dank, dass du {organisation} als {mitgliedschaft} unterstützt. Für das Jahr {jahr} beträgt dein Beitrag {waehrung} {betrag}.

Bitte überweise ihn bis {faellig} mit dem Einzahlungsschein unten. Hast du bereits bezahlt, ist dieses Schreiben erledigt.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.',
        ],
        'mahnung' => [
            'betreff' => 'Erinnerung: Mitgliederbeitrag {jahr}',
            'text' => '{anrede_du}

Vielleicht ist es untergegangen: Dein Mitgliederbeitrag {jahr} von {waehrung} {betrag} ist noch offen. Bitte überweise ihn bis {faellig} mit dem Einzahlungsschein unten.

Hat sich deine Zahlung mit diesem Schreiben gekreuzt, betrachte es als erledigt. Bei Fragen melde dich gern.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.',
        ],
        'mahnung_2' => [
            'betreff' => 'Zweite Erinnerung: Mitgliederbeitrag {jahr}',
            'text' => '{anrede_du}

Dein Mitgliederbeitrag {jahr} von {waehrung} {betrag} ist trotz unserer Erinnerung noch offen. Bitte überweise ihn bis {faellig} mit dem Einzahlungsschein unten.

Kannst du den Beitrag im Moment nicht bezahlen oder möchtest du austreten, melde dich bitte bei uns. Wir finden gemeinsam eine Lösung.

Hat sich deine Zahlung mit diesem Schreiben gekreuzt, betrachte es als erledigt.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein findest du im Anhang. Du kannst den QR-Code direkt in deiner Banking-App scannen.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Spendenbescheinigung {jahr}',
            'text' => '{anrede_du}

Herzlichen Dank für deine Unterstützung im Jahr {jahr}. Wir bestätigen dir gern die folgenden Zuwendungen von insgesamt {waehrung} {betrag} für deine Steuererklärung.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => 'Die Bescheinigung mit allen Zuwendungen findest du als PDF im Anhang. Bewahre sie für deine Steuererklärung auf.',
        ],
        'dankesbrief' => [
            'betreff' => 'Herzlichen Dank für deine Unterstützung',
            'text' => '{anrede_du}

Herzlichen Dank für {spenden_text}. Deine Unterstützung hilft uns sehr.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Herzlichen Dank für eure Unterstützung',
            'text' => '{anrede_du}

Herzlichen Dank für {spenden_text}. Eure Unterstützung hilft uns sehr.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'Stimmen deine Angaben noch?',
            'text' => '{anrede_du}

Damit Rechnungen und Bescheinigungen richtig ankommen, bitten wir dich, deine Adresse und E-Mail kurz zu prüfen. Das dauert eine Minute:

{link}

Ohne Internet? Ruf uns an oder schreib uns, dann übernehmen wir das. Bitte bis {frist}.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Einladung: {sitzung}',
            'text' => "{anrede_du}\n\nWir laden dich herzlich ein.\n\n{sitzung}\n{sitzungsdatum}, {zeit} Uhr\n{ort}\n\nTraktanden\n\n{traktanden}\n\n{hinweis}\n\nFreundliche Grüsse",
            'mail_zusatz' => 'Die Unterlagen findest du im Anhang.',
        ],
        'rundschreiben' => [
            'betreff' => 'Einladung zur Vereinsversammlung',
            'text' => '{anrede_du}

Wir laden euch herzlich zur nächsten Vereinsversammlung ein.

Datum: [Datum]
Zeit: [Zeit]
Ort: [Ort]

Traktanden:
[Traktanden]

Wir freuen uns auf euch.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Online abstimmen: {abstimmung}',
            'text' => "{anrede_du}\n\nIm Hinblick auf die {sitzung} kannst du online abstimmen über:\n\n{fragen}\n\nDein persönlicher Link:\n\n{link}\n\nDie Abstimmung ist geheim und läuft bis {frist}. Du kannst einmal abstimmen. Bitte leite den Link nicht weiter.\n\nFreundliche Grüsse",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Einzahlungsschein',
            'text' => '{anrede_du}

Unten findest du einen Einzahlungsschein für deine Zahlung an {organisation}. Herzlichen Dank.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
    ],
    'sie' => [
        'beitragsrechnung' => [
            'betreff' => 'Mitgliederbeitrag {jahr}',
            'text' => '{anrede}

Herzlichen Dank, dass Sie {organisation} als {mitgliedschaft} unterstützen. Für das Jahr {jahr} beträgt Ihr Beitrag {waehrung} {betrag}.

Bitte überweisen Sie ihn bis {faellig} mit dem Einzahlungsschein unten. Haben Sie bereits bezahlt, ist dieses Schreiben erledigt.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein finden Sie im Anhang. Sie können den QR-Code direkt in Ihrer Banking-App scannen.',
        ],
        'mahnung' => [
            'betreff' => 'Erinnerung: Mitgliederbeitrag {jahr}',
            'text' => '{anrede}

Vielleicht ist es untergegangen: Ihr Mitgliederbeitrag {jahr} von {waehrung} {betrag} ist noch offen. Bitte überweisen Sie ihn bis {faellig} mit dem Einzahlungsschein unten.

Hat sich Ihre Zahlung mit diesem Schreiben gekreuzt, betrachten Sie es als erledigt. Bei Fragen melden Sie sich gern.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein finden Sie im Anhang. Sie können den QR-Code direkt in Ihrer Banking-App scannen.',
        ],
        'mahnung_2' => [
            'betreff' => 'Zweite Erinnerung: Mitgliederbeitrag {jahr}',
            'text' => '{anrede}

Ihr Mitgliederbeitrag {jahr} von {waehrung} {betrag} ist trotz unserer Erinnerung noch offen. Bitte überweisen Sie ihn bis {faellig} mit dem Einzahlungsschein unten.

Können Sie den Beitrag im Moment nicht bezahlen oder möchten Sie austreten, melden Sie sich bitte bei uns. Wir finden gemeinsam eine Lösung.

Hat sich Ihre Zahlung mit diesem Schreiben gekreuzt, betrachten Sie es als erledigt.

Freundliche Grüsse',
            'mail_zusatz' => 'Den Brief mit Einzahlungsschein finden Sie im Anhang. Sie können den QR-Code direkt in Ihrer Banking-App scannen.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Spendenbescheinigung {jahr}',
            'text' => '{anrede}

Herzlichen Dank für Ihre Unterstützung im Jahr {jahr}. Wir bestätigen Ihnen gern die folgenden Zuwendungen von insgesamt {waehrung} {betrag} für Ihre Steuererklärung.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => 'Die Bescheinigung mit allen Zuwendungen finden Sie als PDF im Anhang. Bitte bewahren Sie sie für Ihre Steuererklärung auf.',
        ],
        'dankesbrief' => [
            'betreff' => 'Herzlichen Dank für Ihre Unterstützung',
            'text' => '{anrede}

Herzlichen Dank für {spenden_text}. Ihre Unterstützung hilft uns sehr.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Herzlichen Dank für Ihre Unterstützung',
            'text' => '{anrede}

Herzlichen Dank für {spenden_text}. Ihre Unterstützung hilft uns sehr.

{zuwendungen}

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'Stimmen Ihre Angaben noch?',
            'text' => '{anrede}

Damit Rechnungen und Bescheinigungen richtig ankommen, bitten wir Sie, Ihre Adresse und E-Mail kurz zu prüfen. Das dauert eine Minute:

{link}

Ohne Internet? Rufen Sie uns an oder schreiben Sie uns, dann übernehmen wir das. Bitte bis {frist}.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Einladung: {sitzung}',
            'text' => "{anrede}\n\nWir laden Sie herzlich ein.\n\n{sitzung}\n{sitzungsdatum}, {zeit} Uhr\n{ort}\n\nTraktanden\n\n{traktanden}\n\n{hinweis}\n\nFreundliche Grüsse",
            'mail_zusatz' => 'Die Unterlagen finden Sie im Anhang.',
        ],
        'rundschreiben' => [
            'betreff' => 'Einladung zur Vereinsversammlung',
            'text' => '{anrede}

Wir laden Sie herzlich zur nächsten Vereinsversammlung ein.

Datum: [Datum]
Zeit: [Zeit]
Ort: [Ort]

Traktanden:
[Traktanden]

Wir freuen uns auf Sie.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Online abstimmen: {abstimmung}',
            'text' => "{anrede}\n\nIm Hinblick auf die {sitzung} können Sie online abstimmen über:\n\n{fragen}\n\nIhr persönlicher Link:\n\n{link}\n\nDie Abstimmung ist geheim und läuft bis {frist}. Sie können einmal abstimmen. Bitte leiten Sie den Link nicht weiter.\n\nFreundliche Grüsse",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Einzahlungsschein',
            'text' => '{anrede}

Unten finden Sie einen Einzahlungsschein für Ihre Zahlung an {organisation}. Herzlichen Dank.

Freundliche Grüsse',
            'mail_zusatz' => '',
        ],
    ],
];
