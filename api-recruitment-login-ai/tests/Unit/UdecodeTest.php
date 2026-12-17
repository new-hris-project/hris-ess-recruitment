<?php

namespace Tests\Unit;

use App\Http\Controllers\BaseController;
use Tests\TestCase;

/** A plain value of 25+ letters/digits (the reset password token) was treated as encrypted and lost (17-12-2026). */
class UdecodeTest extends TestCase
{
    public function test_a_plain_hex_token_stays_the_same(): void
    {
        $token = bin2hex(random_bytes(32));

        $this->assertSame($token, (new BaseController())->udecode($token));
    }

    public function test_an_encrypted_value_is_still_decrypted(): void
    {
        $base = new BaseController();

        $this->assertSame('rahasia-uji', $base->udecode($base->uencode('rahasia-uji')));
    }
}
