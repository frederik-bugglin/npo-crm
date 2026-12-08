import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Props = {
    // What gets deleted, e.g. "Beatrice Aeschlimann".
    bezeichnung: string;
    // Noun for headings, e.g. "Kontakt".
    art: string;
    url: string;
    hinweis?: string;
    // Anonymising instead of deleting: same quiet placement, other wording, sent as POST.
    anonymisieren?: boolean;
};

// Deleting is rare and has consequences: it lives at the end of the edit form, set apart from Save,
// as a quiet outline button, and always asks for confirmation.
export function Loeschbereich({ bezeichnung, art, url, hinweis, anonymisieren = false }: Props) {
    const verb = anonymisieren ? 'anonymisieren' : 'löschen';
    const [laeuft, setLaeuft] = useState(false);

    return (
        <section aria-labelledby="loeschen-titel" className="mt-10 border-t pt-6">
            <h2 id="loeschen-titel" className="text-base font-medium">
                {art} {verb}
            </h2>
            <p className="text-muted-foreground mt-1 text-sm">
                {hinweis ?? `${bezeichnung} wird endgültig gelöscht. Das lässt sich nicht rückgängig machen.`}
            </p>
            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="outline"
                        className="mt-3 border-red-700 text-red-800 hover:bg-red-50 hover:text-red-900 dark:border-red-400 dark:text-red-300 dark:hover:bg-red-950 dark:hover:text-red-200"
                    >
                        {art} {verb}…
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {art} {verb}?
                        </DialogTitle>
                        <DialogDescription>
                            {anonymisieren
                                ? `Name, Adresse, Kontaktangaben, Bankverbindungen und Notizen von ${bezeichnung} werden endgültig entfernt. Das lässt sich nicht rückgängig machen.`
                                : `${bezeichnung} wird endgültig gelöscht.`}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="outline">Abbrechen</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={laeuft}
                            onClick={() => {
                                const optionen = { onStart: () => setLaeuft(true), onFinish: () => setLaeuft(false) };
                                if (anonymisieren) router.post(url, {}, optionen);
                                else router.delete(url, optionen);
                            }}
                        >
                            {anonymisieren ? 'Endgültig anonymisieren' : 'Endgültig löschen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
