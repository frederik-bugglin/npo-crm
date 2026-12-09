// Components
import { Head, useForm } from '@inertiajs/react';
import { CircleNotchIcon as LoaderCircle } from '@phosphor-icons/react';
import { FormEventHandler } from 'react';

import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function VerifyEmail({ status }: { status?: string }) {
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <AuthLayout
            title="E-Mail-Adresse bestätigen"
            description="Bitte bestätige deine E-Mail-Adresse mit dem Link, den wir dir eben geschickt haben."
        >
            <Head title="E-Mail bestätigen" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">Ein neuer Bestätigungslink ist unterwegs.</div>
            )}

            <form onSubmit={submit} className="space-y-6 text-center">
                <Button disabled={processing} variant="secondary">
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    Bestätigungsmail erneut senden
                </Button>

                <TextLink href={route('logout')} method="post" className="mx-auto block text-sm">
                    Abmelden
                </TextLink>
            </form>
        </AuthLayout>
    );
}
