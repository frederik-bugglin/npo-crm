{{-- QR code and short code for members who read the letter on paper. --}}
<table class="selbstpflege">
    <tr>
        <td class="qr"><img src="{{ $qr }}" alt=""></td>
        <td>
            Mit dem Handy den Code scannen, oder auf <strong>{{ $adresse }}</strong> diesen Code eingeben:
            <div class="code">{{ $code }}</div>
        </td>
    </tr>
</table>
