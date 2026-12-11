// Wording of the public self-service pages, sent by the server in the member's language and form of address.
export type SelbstpflegeTexte = Record<
    | 'titel'
    | 'danke_seite'
    | 'fragen'
    | 'keine_angabe'
    | 'ergaenzt'
    | 'alles_stimmt'
    | 'korrigieren'
    | 'nachricht'
    | 'nachricht_hinweis'
    | 'senden'
    | 'nochmals'
    | 'danke_titel'
    | 'code_label'
    | 'code_hinweis'
    | 'weiter'
    | 'code_eingeben'
    | 'fehler_eins'
    | 'fehler_mehrere'
    | 'unbekannt_titel'
    | 'abgelaufen_titel'
    | 'frage'
    | 'einleitung'
    | 'schon_eingereicht'
    | 'gilt_erst'
    | 'danke_text'
    | 'code_text'
    | 'unbekannt_text'
    | 'abgelaufen_text'
    | 'erledigt_titel'
    | 'erledigt_text'
    | 'vorwahl',
    string
> & {
    anreden: Record<string, string>;
    felder: Record<string, string>;
    laender: Record<string, string>;
};
