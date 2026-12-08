<?php

namespace Tests\Unit;

use App\Support\PdfTeile;
use PHPUnit\Framework\TestCase;

class PdfTeileTest extends TestCase
{
    public function test_the_part_size_follows_the_memory_limit_of_the_host(): void
    {
        // Measured: an invoice with QR payment part needs about 1.3 MB, the base load about 48 MB.
        $this->assertSame(42, PdfTeile::groesse('128M'));
        $this->assertSame(100, PdfTeile::groesse('256M'));
        $this->assertSame(100, PdfTeile::groesse('1G'));
        $this->assertSame(100, PdfTeile::groesse('-1'));
        $this->assertSame(10, PdfTeile::groesse('64M'));
        $this->assertSame(42, PdfTeile::groesse((string) (128 * 1048576)));
    }
}
