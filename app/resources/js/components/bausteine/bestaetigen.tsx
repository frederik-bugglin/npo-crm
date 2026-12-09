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
import { type ReactNode, useState } from 'react';

/** A button that asks before an action that locks or unlocks data, e.g. closing a period. */
export function Bestaetigen({
    knopf,
    titel,
    text,
    ja,
    ausfuehren,
    variante = 'outline',
    deaktiviert = false,
}: {
    knopf: ReactNode;
    titel: string;
    text: string;
    ja: string;
    ausfuehren: (fertig: () => void) => void;
    variante?: 'default' | 'outline' | 'ghost';
    deaktiviert?: boolean;
}) {
    const [offen, setOffen] = useState(false);
    const [laeuft, setLaeuft] = useState(false);

    return (
        <Dialog open={offen} onOpenChange={setOffen}>
            <DialogTrigger asChild>
                <Button variant={variante} disabled={deaktiviert}>
                    {knopf}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{titel}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Abbrechen</Button>
                    </DialogClose>
                    <Button
                        disabled={laeuft}
                        onClick={() => {
                            setLaeuft(true);
                            ausfuehren(() => {
                                setLaeuft(false);
                                setOffen(false);
                            });
                        }}
                    >
                        {ja}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
