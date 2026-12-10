import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { cn } from '@/lib/utils';

// Long uppercase labels may wrap on phones instead of pushing the page sideways (max-w-full, max-sm:whitespace-normal);
// heights are minimums for the same reason.
const buttonVariants = cva(
    'inline-flex max-w-full shrink-0 items-center justify-center gap-1.5 whitespace-nowrap text-center max-sm:whitespace-normal rounded-none border border-transparent text-base font-extrabold ring-offset-background transition-all select-none focus-visible:outline-hidden focus-visible:ring-3 focus-visible:ring-ring focus-visible:ring-offset-2 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg]:size-3.5 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-primary text-primary-foreground hover:bg-primary/80',
                destructive: 'border-2 border-destructive bg-transparent text-destructive hover:bg-destructive/10',
                outline: 'border-input bg-transparent hover:bg-muted hover:text-foreground',
                secondary: 'bg-secondary text-secondary-foreground hover:bg-[color-mix(in_oklch,var(--secondary),var(--foreground)_5%)]',
                ghost: 'hover:bg-muted hover:text-foreground',
                link: 'text-primary underline underline-offset-4',
            },
            size: {
                default: 'min-h-11 px-5 py-2',
                sm: 'min-h-9 px-3 py-1.5 text-sm',
                lg: 'min-h-12 px-7 py-2',
                icon: 'size-10',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
    asChild?: boolean;
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(({ className, variant, size, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : 'button';
    return <Comp className={cn(buttonVariants({ variant, size, className }))} ref={ref} {...props} />;
});
Button.displayName = 'Button';

export { Button, buttonVariants };
