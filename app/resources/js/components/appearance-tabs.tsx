import { Appearance, useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';
import { type Icon as PhosphorIcon, MonitorIcon as Monitor, MoonIcon as Moon, SunIcon as Sun } from '@phosphor-icons/react';
import { HTMLAttributes } from 'react';

export default function AppearanceToggleTab({ className = '', ...props }: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: PhosphorIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Hell' },
        { value: 'dark', icon: Moon, label: 'Dunkel' },
        { value: 'system', icon: Monitor, label: 'System' },
    ];

    return (
        <div role="group" aria-label="Darstellung" className={cn('inline-flex flex-wrap gap-1 border p-1', className)} {...props}>
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    type="button"
                    aria-pressed={appearance === value}
                    onClick={() => updateAppearance(value)}
                    className={cn(
                        'focus-visible:ring-ring flex min-h-9 items-center px-3.5 py-1.5 transition-colors focus-visible:ring-2 focus-visible:outline-none',
                        appearance === value ? 'bg-foreground text-background' : 'text-foreground hover:bg-muted',
                    )}
                >
                    <Icon aria-hidden className="-ml-1 h-4 w-4" />
                    <span className="ml-1.5 text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}
