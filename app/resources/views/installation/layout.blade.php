<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titel') · npo-crm</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-background text-foreground font-sans antialiased">
    <main class="mx-auto grid max-w-2xl gap-6 px-4 py-8 sm:py-12">
        @yield('inhalt')
    </main>
</body>
</html>
