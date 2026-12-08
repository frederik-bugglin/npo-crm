<?php

// Fixed wording in letters, receipts and their e-mails, per language of the recipient.
return [
    'anrede' => [
        'frau' => 'Sehr geehrte Frau :nachname',
        'herr' => 'Sehr geehrter Herr :nachname',
        'person' => 'Guten Tag :name',
        'organisation' => 'Sehr geehrte Damen und Herren',
        'leer' => 'Guten Tag',
    ],
    'anrede_du' => [
        'frau' => 'Liebe :vorname',
        'herr' => 'Lieber :vorname',
        'person' => 'Hallo :vorname',
        'organisation' => 'Guten Tag',
        'leer' => 'Hallo',
    ],
    // Line above the name in the address field.
    'anschrift' => ['frau' => 'Frau', 'herr' => 'Herr'],
    'spenden_text' => [
        'du' => ['eine' => 'deine Spende von CHF :betrag vom :datum', 'mehrere' => 'deine :anzahl Spenden von insgesamt CHF :betrag'],
        'sie' => ['eine' => 'Ihre Spende von CHF :betrag vom :datum', 'mehrere' => 'Ihre :anzahl Spenden von insgesamt CHF :betrag'],
    ],
    'datum' => 'Datum',
    'zuwendung' => 'Zuwendung',
    'total' => 'Total',
    'spende' => 'Spende',
    'goennerbeitrag' => 'Gönnerbeitrag',
    'beitrag' => 'Beitrag :jahr',
    'bescheinigung_nr' => 'Bescheinigung Nr. :nummer',
    'korrigiert' => ', korrigierte Fassung :version: ersetzt alle früheren Fassungen dieser Nummer',
    'hinweis' => 'Für die Zuwendungen wurden keine Gegenleistungen erbracht. Der Verein ist wegen Gemeinnützigkeit von den Steuern befreit; Zuwendungen können im Rahmen der gesetzlichen Bestimmungen vom steuerbaren Einkommen abgezogen werden.',
    'selbstpflege_qr' => 'Mit dem Handy den Code scannen, oder auf :adresse diesen Code eingeben:',
    'seite' => 'Seite :seite von :total',
];
