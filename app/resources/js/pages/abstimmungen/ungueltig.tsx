import OeffentlichLayout from '@/layouts/oeffentlich-layout';

export default function Ungueltig() {
    return (
        <OeffentlichLayout titel="Link nicht gültig">
            <h1 className="titel-seite">Link nicht gültig</h1>
            <p>Dieser Abstimmungslink gilt nicht. Bitte prüfe, ob du ihn vollständig kopiert hast, oder frage bei deinem Verein nach.</p>
        </OeffentlichLayout>
    );
}
