import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export default function AppLogo() {
    const verein = usePage<SharedData>().props.verein;

    return (
        <div className="grid flex-1 text-left">
            <span className="truncate text-sm leading-tight font-semibold">{verein || 'npo-crm'}</span>
        </div>
    );
}
