<?php

namespace Tests\Feature;

use App\Services\TicketQr;
use Tests\TestCase;

/* Le QR du billet doit être une image PNG lisible. */
class TicketQrTest extends TestCase
{
    public function test_ticket_qr_png_decodes_to_the_access_code(): void
    {
        $payload = 'GRADIN|GRD-4821|A05|03|N2';
        $png = (new TicketQr)->png($payload, 8, 4);

        $this->assertStringStartsWith("\x89PNG", $png);

        $path = tempnam(sys_get_temp_dir(), 'gradin-qr');
        $this->assertNotFalse($path);
        file_put_contents($path, $png);

        if (! is_executable('/usr/bin/zbarimg')) {
            @unlink($path);
            $this->markTestSkipped('zbarimg absent : le PNG est produit, la lecture machine n\'est pas vérifiée ici.');
        }

        $decoded = trim((string) shell_exec('zbarimg -q --raw '.escapeshellarg($path)));
        @unlink($path);

        $this->assertSame($payload, $decoded);
    }
}
