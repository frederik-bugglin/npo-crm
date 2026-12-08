export default function HeadingSmall({ title, description }: { title: string; description?: string }) {
    return (
        <header>
            <h2 className="titel-abschnitt mb-0.5">{title}</h2>
            {description && <p className="text-muted-foreground text-sm">{description}</p>}
        </header>
    );
}
