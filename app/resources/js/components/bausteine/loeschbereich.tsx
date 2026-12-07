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
};

// Deleting is rare and has consequences: it lives at the end of the edit form, set apart from Save,
// as a quiet outline button, and always asks for confirmation.
export function Loeschbereich({ bezeichnung, art, url, hinweis }: Props) {
    const [laeuft, setLaeuft] = useState(false);

    return (
        <section aria-labelledby="loeschen-titel" className="mt-10 border-t pt-6">
            <h2 id="loeschen-titel" className="text-base font-medium">
                {art} löschen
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
                        {art} löschen…
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{art} löschen?</DialogTitle>
                        <DialogDescription>{bezeichnung} wird endgültig gelöscht.</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="outline">Abbrechen</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            disabled={laeuft}
                            onClick={() => router.delete(url, { onStart: () => setLaeuft(true), onFinish: () => setLaeuft(false) })}
                        >
                            Endgültig löschen
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
