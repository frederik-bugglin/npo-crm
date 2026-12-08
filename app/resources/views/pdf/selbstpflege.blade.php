{{-- QR code and short code for members who read the letter on paper. --}}
<table class="selbstpflege">
    <tr>
        <td class="qr"><img src="{{ $qr }}" alt=""></td>
        <td>
            {!! __('brief.selbstpflege_qr', ['adresse' => '<strong>'.e($adresse).'</strong>'], $sprache ?? 'de') !!}
            <div class="code">{{ $code }}</div>
        </td>
    </tr>
</table>
