<?php

namespace Tests\Unit;

use App\Services\UserDataHasher;
use PHPUnit\Framework\TestCase;

/**
 * Normalización de correo y teléfono antes de cifrarlos para Google y Meta (ANA-02, ANA-03).
 */
class UserDataHasherTest extends TestCase
{
    private UserDataHasher $hasher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hasher = new UserDataHasher;
    }

    public function test_completa_el_indicativo_del_pais_del_cliente(): void
    {
        $this->assertSame('+573001234567', $this->hasher->phoneE164('300 123 4567', 'CO'));
        $this->assertSame('+573001234567', $this->hasher->phoneE164('(300) 123-4567', 'CO'));
    }

    public function test_respeta_el_indicativo_escrito_por_el_usuario(): void
    {
        $this->assertSame('+573001234567', $this->hasher->phoneE164('+57 300 123 4567', 'CO'));
        $this->assertSame('+573001234567', $this->hasher->phoneE164('573001234567', 'CO'));
        $this->assertSame('+5511987654321', $this->hasher->phoneE164('0055 11 98765-4321', 'CO'));
        // En Brasil el código de área 55 no se confunde con el indicativo del país
        $this->assertSame('+5555987654321', $this->hasher->phoneE164('55 98765-4321', 'BR'));
    }

    public function test_descarta_telefonos_que_no_se_pueden_completar(): void
    {
        $this->assertNull($this->hasher->phoneE164(null, 'CO'));
        $this->assertNull($this->hasher->phoneE164('123', 'CO'));
        $this->assertNull($this->hasher->phoneE164('3001234567', 'ZZ'));
    }

    public function test_normaliza_el_correo_para_google(): void
    {
        $this->assertSame('ana@example.com', $this->hasher->googleEmail('  Ana@Example.com '));
        $this->assertSame('anaperez@gmail.com', $this->hasher->googleEmail('Ana.Perez@gmail.com'));
    }

    public function test_datos_para_google(): void
    {
        $data = $this->hasher->forGoogle('Ana.Perez@Gmail.com', '3001234567', 'CO');

        $this->assertSame([
            'sha256_email_address' => hash('sha256', 'anaperez@gmail.com'),
            'sha256_phone_number' => hash('sha256', '+573001234567'),
        ], $data);
        $this->assertSame([], $this->hasher->forGoogle(null, null, 'CO'));
    }

    public function test_datos_para_meta(): void
    {
        $data = $this->hasher->forMeta('Ana.Perez@Gmail.com', '3001234567', 'Ana Pérez', 'CO');

        $this->assertSame([
            // Meta no quita los puntos de Gmail y pide el teléfono sin "+"
            'em' => [hash('sha256', 'ana.perez@gmail.com')],
            'ph' => [hash('sha256', '573001234567')],
            'fn' => [hash('sha256', 'ana')],
            'country' => [hash('sha256', 'co')],
        ], $data);
    }
}
