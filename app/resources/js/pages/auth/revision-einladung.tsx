import { Head, useForm } from '@inertiajs/react';
import { CircleNotchIcon as LoaderCircle } from '@phosphor-icons/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

type Props = { name: string; email: string; organisation: string | null; gueltigBis: string; url: string };

export default function RevisionEinladung({ name, email, organisation, gueltigBis, url }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '', password_confirmation: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(url, { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout
            title="Revisionszugang"
            description={`Hallo ${name}. ${organisation ?? 'Die Organisation'} gibt dir Lesezugang auf die Buchhaltung bis ${gueltigBis}. Setze dein Passwort, dann geht es los.`}
        >
            <Head title="Revisionszugang" />
            <form onSubmit={submit} className="grid gap-6">
                <div className="grid gap-2">
                    <Label htmlFor="email">E-Mail</Label>
                    <Input id="email" type="email" name="email" autoComplete="username" value={email} readOnly />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password">Passwort</Label>
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        value={data.password}
                        autoFocus
                        onChange={(e) => setData('password', e.target.value)}
                        aria-invalid={Boolean(errors.password)}
                        aria-describedby={errors.password ? 'password-fehler' : undefined}
                    />
                    <InputError id="password-fehler" message={errors.password} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password_confirmation">Passwort wiederholen</Label>
                    <Input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        value={data.password_confirmation}
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                    />
                </div>
                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="animate-spin" />}
                    Passwort setzen
                </Button>
            </form>
        </AuthLayout>
    );
}
