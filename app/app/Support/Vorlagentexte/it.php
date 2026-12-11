<?php

// Built-in letter texts in Italian: "du" uses tu, "sie" uses Lei. Placeholders in braces, see StandardVorlagen.
return [
    'du' => [
        'beitragsrechnung' => [
            'betreff' => 'Quota sociale {jahr}',
            'text' => "{anrede_du}\n\nGrazie di sostenere {organisation} come {mitgliedschaft}. Per l’anno {jahr} la tua quota ammonta a {waehrung} {betrag}.\n\nTi preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto. Se hai già pagato, non tenere conto di questo scritto.\n\nUn caro saluto",
            'mail_zusatz' => 'In allegato trovi la lettera con la polizza di versamento. Puoi scansionare il codice QR direttamente con la tua app bancaria.',
        ],
        'mahnung' => [
            'betreff' => 'Promemoria: quota sociale {jahr}',
            'text' => "{anrede_du}\n\nForse ti è sfuggito: la tua quota sociale {jahr} di {waehrung} {betrag} risulta ancora aperta. Ti preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto.\n\nSe il tuo pagamento si è incrociato con questo scritto, non tenerne conto. Per domande scrivici pure.\n\nUn caro saluto",
            'mail_zusatz' => 'In allegato trovi la lettera con la polizza di versamento. Puoi scansionare il codice QR direttamente con la tua app bancaria.',
        ],
        'mahnung_2' => [
            'betreff' => 'Secondo promemoria: quota sociale {jahr}',
            'text' => "{anrede_du}\n\nNonostante il nostro promemoria, la tua quota sociale {jahr} di {waehrung} {betrag} risulta ancora aperta. Ti preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto.\n\nSe al momento non puoi pagare la quota o desideri dimetterti, contattaci. Troveremo insieme una soluzione.\n\nSe il tuo pagamento si è incrociato con questo scritto, non tenerne conto.\n\nUn caro saluto",
            'mail_zusatz' => 'In allegato trovi la lettera con la polizza di versamento. Puoi scansionare il codice QR direttamente con la tua app bancaria.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Attestazione di donazione {jahr}',
            'text' => "{anrede_du}\n\nGrazie di cuore per il tuo sostegno nell’anno {jahr}. Ti confermiamo volentieri le seguenti liberalità per un totale di {waehrung} {betrag} per la tua dichiarazione d’imposta.\n\n{zuwendungen}\n\nUn caro saluto",
            'mail_zusatz' => 'In allegato trovi l’attestazione con tutte le liberalità in formato PDF. Conservala per la tua dichiarazione d’imposta.',
        ],
        'dankesbrief' => [
            'betreff' => 'Grazie per il tuo sostegno',
            'text' => "{anrede_du}\n\nGrazie di cuore per {spenden_text}. Il tuo sostegno ci aiuta molto.\n\n{zuwendungen}\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Grazie per il vostro sostegno',
            'text' => "{anrede_du}\n\nGrazie di cuore per {spenden_text}. Il vostro sostegno ci aiuta molto.\n\n{zuwendungen}\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'I tuoi dati sono ancora corretti?',
            'text' => "{anrede_du}\n\nAffinché fatture e attestazioni arrivino all’indirizzo giusto, ti preghiamo di verificare brevemente il tuo indirizzo e la tua e-mail. Ci vuole un minuto:\n\n{link}\n\nNon hai accesso a Internet? Telefonaci o scrivici, ce ne occuperemo noi. Entro il {frist}, per favore.\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Invito: {sitzung}',
            'text' => "{anrede_du}\n\nAbbiamo il piacere di invitarti.\n\n{sitzung}\n{sitzungsdatum}, ore {zeit}\n{ort}\n\nOrdine del giorno\n\n{traktanden}\n\n{hinweis}\n\nUn caro saluto",
            'mail_zusatz' => 'Trovi i documenti in allegato.',
        ],
        'rundschreiben' => [
            'betreff' => 'Invito all’assemblea generale',
            'text' => "{anrede_du}\n\nVi invitiamo cordialmente alla nostra prossima assemblea generale.\n\nData: [data]\nOra: [ora]\nLuogo: [luogo]\n\nOrdine del giorno:\n[ordine del giorno]\n\nSaremo lieti di vedervi.\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Votare online: {abstimmung}',
            'text' => "{anrede_du}\n\nIn vista della seduta «{sitzung}» puoi votare online su:\n\n{fragen}\n\nIl tuo link personale:\n\n{link}\n\nIl voto è segreto e dura fino al {frist}. Puoi votare una sola volta. Ti preghiamo di non inoltrare il link.\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Polizza di versamento',
            'text' => "{anrede_du}\n\nQui sotto trovi una polizza di versamento per il tuo pagamento a {organisation}. Grazie di cuore.\n\nUn caro saluto",
            'mail_zusatz' => '',
        ],
    ],
    'sie' => [
        'beitragsrechnung' => [
            'betreff' => 'Quota sociale {jahr}',
            'text' => "{anrede}\n\nLa ringraziamo di sostenere {organisation} come {mitgliedschaft}. Per l’anno {jahr} la Sua quota ammonta a {waehrung} {betrag}.\n\nLa preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto. Se ha già pagato, non tenga conto di questo scritto.\n\nCordiali saluti",
            'mail_zusatz' => 'In allegato trova la lettera con la polizza di versamento. Può scansionare il codice QR direttamente con la Sua app bancaria.',
        ],
        'mahnung' => [
            'betreff' => 'Promemoria: quota sociale {jahr}',
            'text' => "{anrede}\n\nForse Le è sfuggito: la Sua quota sociale {jahr} di {waehrung} {betrag} risulta ancora aperta. La preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto.\n\nSe il Suo pagamento si è incrociato con questo scritto, non ne tenga conto. Per domande siamo volentieri a disposizione.\n\nCordiali saluti",
            'mail_zusatz' => 'In allegato trova la lettera con la polizza di versamento. Può scansionare il codice QR direttamente con la Sua app bancaria.',
        ],
        'mahnung_2' => [
            'betreff' => 'Secondo promemoria: quota sociale {jahr}',
            'text' => "{anrede}\n\nNonostante il nostro promemoria, la Sua quota sociale {jahr} di {waehrung} {betrag} risulta ancora aperta. La preghiamo di versarla entro il {faellig} con la polizza di versamento qui sotto.\n\nSe al momento non può pagare la quota o desidera dimettersi, La preghiamo di contattarci. Troveremo insieme una soluzione.\n\nSe il Suo pagamento si è incrociato con questo scritto, non ne tenga conto.\n\nCordiali saluti",
            'mail_zusatz' => 'In allegato trova la lettera con la polizza di versamento. Può scansionare il codice QR direttamente con la Sua app bancaria.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Attestazione di donazione {jahr}',
            'text' => "{anrede}\n\nLa ringraziamo di cuore per il Suo sostegno nell’anno {jahr}. Le confermiamo volentieri le seguenti liberalità per un totale di {waehrung} {betrag} per la Sua dichiarazione d’imposta.\n\n{zuwendungen}\n\nCordiali saluti",
            'mail_zusatz' => 'In allegato trova l’attestazione con tutte le liberalità in formato PDF. La conservi per la Sua dichiarazione d’imposta.',
        ],
        'dankesbrief' => [
            'betreff' => 'Grazie per il Suo sostegno',
            'text' => "{anrede}\n\nLa ringraziamo di cuore per {spenden_text}. Il Suo sostegno ci aiuta molto.\n\n{zuwendungen}\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Grazie per il Vostro sostegno',
            'text' => "{anrede}\n\nVi ringraziamo di cuore per {spenden_text}. Il Vostro sostegno ci aiuta molto.\n\n{zuwendungen}\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'I Suoi dati sono ancora corretti?',
            'text' => "{anrede}\n\nAffinché fatture e attestazioni arrivino all’indirizzo giusto, La preghiamo di verificare brevemente il Suo indirizzo e la Sua e-mail. Ci vuole un minuto:\n\n{link}\n\nNon ha accesso a Internet? Ci telefoni o ci scriva, ce ne occuperemo noi. Entro il {frist}, per favore.\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Invito: {sitzung}',
            'text' => "{anrede}\n\nAbbiamo il piacere di invitarLa.\n\n{sitzung}\n{sitzungsdatum}, ore {zeit}\n{ort}\n\nOrdine del giorno\n\n{traktanden}\n\n{hinweis}\n\nCordiali saluti",
            'mail_zusatz' => 'Trova i documenti in allegato.',
        ],
        'rundschreiben' => [
            'betreff' => 'Invito all’assemblea generale',
            'text' => "{anrede}\n\nVi invitiamo cordialmente alla nostra prossima assemblea generale.\n\nData: [data]\nOra: [ora]\nLuogo: [luogo]\n\nOrdine del giorno:\n[ordine del giorno]\n\nSaremo lieti di accogliervi.\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Votare online: {abstimmung}',
            'text' => "{anrede}\n\nIn vista della seduta «{sitzung}» può votare online su:\n\n{fragen}\n\nIl Suo link personale:\n\n{link}\n\nIl voto è segreto e dura fino al {frist}. Può votare una sola volta. La preghiamo di non inoltrare il link.\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Polizza di versamento',
            'text' => "{anrede}\n\nQui sotto trova una polizza di versamento per il Suo pagamento a {organisation}. Grazie di cuore.\n\nCordiali saluti",
            'mail_zusatz' => '',
        ],
    ],
];
