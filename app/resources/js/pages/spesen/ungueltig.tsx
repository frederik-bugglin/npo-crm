import OeffentlichLayout from '@/layouts/oeffentlich-layout';

export default function Ungueltig() {
    return (
        <OeffentlichLayout titel="Link nicht gültig">
            <h1 className="titel-seite">Link nicht gültig</h1>
            <p>Dieser Spesenlink gilt nicht mehr. Bitte frage bei der Kasse deines Vereins nach einem neuen Link.</p>
        </OeffentlichLayout>
    );
}
