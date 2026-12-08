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

// Small, quiet removal of a sub-entry (bank account, relationship). Always confirms first.
export function EntfernenKnopf({ was, url }: { was: string; url: string }) {
    const [laeuft, setLaeuft] = useState(false);
    const [offen, setOffen] = useState(false);

    return (
        <Dialog open={offen} onOpenChange={setOffen}>
            <DialogTrigger asChild>
                <Button variant="ghost" size="sm" className="text-muted-foreground">
                    Entfernen<span className="sr-only">: {was}</span>
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Entfernen?</DialogTitle>
                    <DialogDescription>{was} wird entfernt.</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Abbrechen</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        disabled={laeuft}
                        onClick={() =>
                            router.delete(url, {
                                preserveScroll: true,
                                onStart: () => setLaeuft(true),
                                onFinish: () => {
                                    setLaeuft(false);
                                    setOffen(false);
                                },
                            })
                        }
                    >
                        Entfernen
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
