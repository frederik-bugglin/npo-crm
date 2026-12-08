{{-- Text field with label, hint and error. Expects $name, $label; optional $typ, $hinweis, $auto, $pflicht. --}}
@php($fehlerId = $fehler->has($name) ? "{$name}-fehler" : null)
@php($hinweisId = ! empty($hinweis) ? "{$name}-hinweis" : null)
<div class="grid gap-1.5">
    <label for="{{ $name }}" class="text-sm font-medium">{{ $label }}@if (! ($pflicht ?? true)) <span class="text-muted-foreground font-normal">(optional)</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $typ ?? 'text' }}"
        @if (($typ ?? 'text') !== 'password') value="{{ $alt[$name] ?? '' }}" @endif
        @if (! empty($auto)) autocomplete="{{ $auto }}" @endif
        @if ($fehlerId) aria-invalid="true" @endif
        @if ($fehlerId || $hinweisId) aria-describedby="{{ trim($hinweisId.' '.$fehlerId) }}" @endif
        class="border-input bg-background focus-visible:ring-ring h-11 w-full rounded-md border px-3 text-base focus-visible:ring-2 focus-visible:outline-none aria-invalid:border-red-600">
    @if ($hinweisId)<p id="{{ $hinweisId }}" class="text-muted-foreground text-sm">{{ $hinweis }}</p>@endif
    @if ($fehlerId)<p id="{{ $fehlerId }}" class="text-sm text-red-700">{{ $fehler->first($name) }}</p>@endif
</div>
