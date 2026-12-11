<?php

// Built-in letter texts in French: "du" uses tu, "sie" uses vous. Placeholders in braces, see StandardVorlagen.
return [
    'du' => [
        'beitragsrechnung' => [
            'betreff' => 'Cotisation de membre {jahr}',
            'text' => "{anrede_du}\n\nMerci de soutenir {organisation} en tant que {mitgliedschaft}. Pour l’année {jahr}, ta cotisation s’élève à {waehrung} {betrag}.\n\nMerci de la verser d’ici au {faellig} avec le bulletin de versement ci-dessous. Si tu as déjà payé, ce courrier est sans objet.\n\nAmicalement",
            'mail_zusatz' => 'Tu trouveras la lettre avec le bulletin de versement en pièce jointe. Tu peux scanner le code QR directement avec ton application bancaire.',
        ],
        'mahnung' => [
            'betreff' => 'Rappel : cotisation de membre {jahr}',
            'text' => "{anrede_du}\n\nCela t’a peut-être échappé : ta cotisation {jahr} de {waehrung} {betrag} est encore ouverte. Merci de la verser d’ici au {faellig} avec le bulletin de versement ci-dessous.\n\nSi ton paiement a croisé ce courrier, n’en tiens pas compte. Pour toute question, n’hésite pas à nous contacter.\n\nAmicalement",
            'mail_zusatz' => 'Tu trouveras la lettre avec le bulletin de versement en pièce jointe. Tu peux scanner le code QR directement avec ton application bancaire.',
        ],
        'mahnung_2' => [
            'betreff' => 'Deuxième rappel : cotisation de membre {jahr}',
            'text' => "{anrede_du}\n\nMalgré notre rappel, ta cotisation {jahr} de {waehrung} {betrag} est toujours ouverte. Merci de la verser d’ici au {faellig} avec le bulletin de versement ci-dessous.\n\nSi tu ne peux pas payer la cotisation pour le moment ou si tu souhaites démissionner, contacte-nous. Nous trouverons ensemble une solution.\n\nSi ton paiement a croisé ce courrier, n’en tiens pas compte.\n\nAmicalement",
            'mail_zusatz' => 'Tu trouveras la lettre avec le bulletin de versement en pièce jointe. Tu peux scanner le code QR directement avec ton application bancaire.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Attestation de dons {jahr}',
            'text' => "{anrede_du}\n\nMerci de tout cœur pour ton soutien en {jahr}. Nous te confirmons volontiers les libéralités suivantes, d’un montant total de {waehrung} {betrag}, pour ta déclaration d’impôt.\n\n{zuwendungen}\n\nAmicalement",
            'mail_zusatz' => 'Tu trouveras l’attestation avec toutes les libéralités en PDF en pièce jointe. Conserve-la pour ta déclaration d’impôt.',
        ],
        'dankesbrief' => [
            'betreff' => 'Merci pour ton soutien',
            'text' => "{anrede_du}\n\nMerci de tout cœur pour {spenden_text}. Ton soutien nous aide beaucoup.\n\n{zuwendungen}\n\nAmicalement",
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Merci pour votre soutien',
            'text' => "{anrede_du}\n\nMerci de tout cœur pour {spenden_text}. Votre soutien nous aide beaucoup.\n\n{zuwendungen}\n\nAmicalement",
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'Tes coordonnées sont-elles à jour ?',
            'text' => "{anrede_du}\n\nAfin que les factures et les attestations arrivent à la bonne adresse, nous te prions de vérifier brièvement ton adresse et ton e-mail. Cela prend une minute :\n\n{link}\n\nPas d’accès à Internet ? Appelle-nous ou écris-nous, nous nous en chargerons. Merci de le faire d’ici au {frist}.\n\nAmicalement",
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Invitation : {sitzung}',
            'text' => "{anrede_du}\n\nNous avons le plaisir de t’inviter.\n\n{sitzung}\n{sitzungsdatum}, {zeit}\n{ort}\n\nOrdre du jour\n\n{traktanden}\n\n{hinweis}\n\nAmicalement",
            'mail_zusatz' => 'Tu trouveras les documents en annexe.',
        ],
        'rundschreiben' => [
            'betreff' => 'Invitation à l’assemblée générale',
            'text' => "{anrede_du}\n\nNous vous invitons cordialement à notre prochaine assemblée générale.\n\nDate : [date]\nHeure : [heure]\nLieu : [lieu]\n\nOrdre du jour :\n[ordre du jour]\n\nNous nous réjouissons de vous voir.\n\nAmicalement",
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Voter en ligne : {abstimmung}',
            'text' => "{anrede_du}\n\nEn vue de la séance « {sitzung} », tu peux voter en ligne sur :\n\n{fragen}\n\nTon lien personnel :\n\n{link}\n\nLe vote est secret et dure jusqu’au {frist}. Tu peux voter une seule fois. Merci de ne pas transmettre ce lien.\n\nAmicalement",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Bulletin de versement',
            'text' => "{anrede_du}\n\nTu trouveras ci-dessous un bulletin de versement pour ton paiement à {organisation}. Un grand merci.\n\nAmicalement",
            'mail_zusatz' => '',
        ],
    ],
    'sie' => [
        'beitragsrechnung' => [
            'betreff' => 'Cotisation de membre {jahr}',
            'text' => "{anrede}\n\nMerci de soutenir {organisation} en tant que {mitgliedschaft}. Pour l’année {jahr}, votre cotisation s’élève à {waehrung} {betrag}.\n\nNous vous prions de la verser d’ici au {faellig} au moyen du bulletin de versement ci-dessous. Si vous avez déjà payé, ce courrier est sans objet.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => 'Vous trouverez la lettre avec le bulletin de versement en pièce jointe. Vous pouvez scanner le code QR directement avec votre application bancaire.',
        ],
        'mahnung' => [
            'betreff' => 'Rappel : cotisation de membre {jahr}',
            'text' => "{anrede}\n\nCela vous a peut-être échappé : votre cotisation {jahr} de {waehrung} {betrag} est encore ouverte. Nous vous prions de la verser d’ici au {faellig} au moyen du bulletin de versement ci-dessous.\n\nSi votre paiement a croisé ce courrier, veuillez ne pas en tenir compte. Pour toute question, n’hésitez pas à nous contacter.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => 'Vous trouverez la lettre avec le bulletin de versement en pièce jointe. Vous pouvez scanner le code QR directement avec votre application bancaire.',
        ],
        'mahnung_2' => [
            'betreff' => 'Deuxième rappel : cotisation de membre {jahr}',
            'text' => "{anrede}\n\nMalgré notre rappel, votre cotisation {jahr} de {waehrung} {betrag} est toujours ouverte. Nous vous prions de la verser d’ici au {faellig} au moyen du bulletin de versement ci-dessous.\n\nSi vous ne pouvez pas payer la cotisation pour le moment ou si vous souhaitez démissionner, merci de nous contacter. Nous trouverons ensemble une solution.\n\nSi votre paiement a croisé ce courrier, veuillez ne pas en tenir compte.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => 'Vous trouverez la lettre avec le bulletin de versement en pièce jointe. Vous pouvez scanner le code QR directement avec votre application bancaire.',
        ],
        'spendenbescheinigung' => [
            'betreff' => 'Attestation de dons {jahr}',
            'text' => "{anrede}\n\nMerci de tout cœur pour votre soutien en {jahr}. Nous vous confirmons volontiers les libéralités suivantes, d’un montant total de {waehrung} {betrag}, pour votre déclaration d’impôt.\n\n{zuwendungen}\n\nAvec nos meilleures salutations",
            'mail_zusatz' => 'Vous trouverez l’attestation avec toutes les libéralités en PDF en pièce jointe. Veuillez la conserver pour votre déclaration d’impôt.',
        ],
        'dankesbrief' => [
            'betreff' => 'Merci pour votre soutien',
            'text' => "{anrede}\n\nMerci de tout cœur pour {spenden_text}. Votre soutien nous aide beaucoup.\n\n{zuwendungen}\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
        'dankesbrief_haushalt' => [
            'betreff' => 'Merci pour votre soutien',
            'text' => "{anrede}\n\nMerci de tout cœur pour {spenden_text}. Votre soutien nous aide beaucoup.\n\n{zuwendungen}\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
        'selbstpflege' => [
            'betreff' => 'Vos coordonnées sont-elles à jour ?',
            'text' => "{anrede}\n\nAfin que les factures et les attestations arrivent à la bonne adresse, nous vous prions de vérifier brièvement votre adresse et votre e-mail. Cela prend une minute :\n\n{link}\n\nPas d’accès à Internet ? Appelez-nous ou écrivez-nous, nous nous en chargerons. Merci de le faire d’ici au {frist}.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
        'einladung' => [
            'betreff' => 'Invitation : {sitzung}',
            'text' => "{anrede}\n\nNous avons le plaisir de vous inviter.\n\n{sitzung}\n{sitzungsdatum}, {zeit}\n{ort}\n\nOrdre du jour\n\n{traktanden}\n\n{hinweis}\n\nAvec nos meilleures salutations",
            'mail_zusatz' => 'Vous trouverez les documents en annexe.',
        ],
        'rundschreiben' => [
            'betreff' => 'Invitation à l’assemblée générale',
            'text' => "{anrede}\n\nNous vous invitons cordialement à notre prochaine assemblée générale.\n\nDate : [date]\nHeure : [heure]\nLieu : [lieu]\n\nOrdre du jour :\n[ordre du jour]\n\nNous nous réjouissons de vous accueillir.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
        'abstimmung' => [
            'betreff' => 'Voter en ligne : {abstimmung}',
            'text' => "{anrede}\n\nEn vue de la séance « {sitzung} », vous pouvez voter en ligne sur :\n\n{fragen}\n\nVotre lien personnel :\n\n{link}\n\nLe vote est secret et dure jusqu’au {frist}. Vous pouvez voter une seule fois. Merci de ne pas transmettre ce lien.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
        'brief' => [
            'betreff' => 'Bulletin de versement',
            'text' => "{anrede}\n\nVous trouverez ci-dessous un bulletin de versement pour votre paiement à {organisation}. Un grand merci.\n\nAvec nos meilleures salutations",
            'mail_zusatz' => '',
        ],
    ],
];
