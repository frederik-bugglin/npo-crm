import { SidebarProvider } from '@/components/ui/sidebar';
import { useState } from 'react';

interface AppShellProps {
    children: React.ReactNode;
    variant?: 'header' | 'sidebar';
}

// Storage can be blocked (private mode, strict settings); the sidebar then starts open and forgets its state.
const sidebarGespeichert = () => {
    try {
        return localStorage.getItem('sidebar') !== 'false';
    } catch {
        return true;
    }
};

export function AppShell({ children, variant = 'header' }: AppShellProps) {
    const [isOpen, setIsOpen] = useState(sidebarGespeichert);

    const handleSidebarChange = (open: boolean) => {
        setIsOpen(open);
        try {
            localStorage.setItem('sidebar', String(open));
        } catch {
            // Not persisted.
        }
    };

    if (variant === 'header') {
        return <div className="flex min-h-screen w-full flex-col">{children}</div>;
    }

    return (
        <SidebarProvider defaultOpen={isOpen} open={isOpen} onOpenChange={handleSidebarChange}>
            {children}
        </SidebarProvider>
    );
}
