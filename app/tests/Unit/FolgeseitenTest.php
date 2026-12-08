<?php

namespace Tests\Unit;

use App\Support\Folgeseiten;
use PHPUnit\Framework\TestCase;

class FolgeseitenTest extends TestCase
{
    public function test_only_continuation_pages_get_a_header_counted_per_letter(): void
    {
        // Three letters in one PDF: pages 1-3, 4, 5-6.
        $anfaenge = [1 => 'Anna Muster · Spendenbescheinigung 2026', 4 => 'Beat Beispiel · Spendenbescheinigung 2026', 5 => 'Clara Test · Spendenbescheinigung 2026'];

        $this->assertNull(Folgeseiten::kopfzeile($anfaenge, 1, 6));
        $this->assertSame('Anna Muster · Spendenbescheinigung 2026 · Seite 2 von 3', Folgeseiten::kopfzeile($anfaenge, 2, 6));
        $this->assertSame('Anna Muster · Spendenbescheinigung 2026 · Seite 3 von 3', Folgeseiten::kopfzeile($anfaenge, 3, 6));
        $this->assertNull(Folgeseiten::kopfzeile($anfaenge, 4, 6));
        $this->assertNull(Folgeseiten::kopfzeile($anfaenge, 5, 6));
        $this->assertSame('Clara Test · Spendenbescheinigung 2026 · Seite 2 von 2', Folgeseiten::kopfzeile($anfaenge, 6, 6));
        $this->assertSame('Seite 2 von 2', Folgeseiten::kopfzeile([1 => ''], 2, 2));
        $this->assertNull(Folgeseiten::kopfzeile([], 1, 1));
    }
}
