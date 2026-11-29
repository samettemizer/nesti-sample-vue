<?php

namespace Tests\Unit;

use App\Domains\Authentication\Services\IdentityPassword;
use PHPUnit\Framework\TestCase;

final class IdentityPasswordTest extends TestCase
{
    public function test_identity_v2_and_v3_known_vectors(): void
    {
        $passwords = new IdentityPassword;
        foreach (['AAABAgMEBQYHCAkKCwwNDg9GMHn+k+be16c95uEkfENeY3HEm/6lq2QEjx6kaKk5iA==', 'AQAAAAIAAYagAAAAEAABAgMEBQYHCAkKCwwNDg9GFpU1lMGvfIo3bIZZlqWUJAOKnJRIqQkark+7oqSRJw=='] as $hash) {
            $this->assertTrue($passwords->verify('IdentityTest123!', $hash));
            $this->assertFalse($passwords->verify('incorrect', $hash));
        }
    }

    public function test_new_hash_has_identity_v3_sha512_header(): void
    {
        $passwords = new IdentityPassword;
        $hash = $passwords->hash('StrongPassword123');
        $bytes = base64_decode($hash, true);
        $this->assertSame(61, strlen($bytes));
        $this->assertSame("\x01".pack('NNN', 2, 100000, 16), substr($bytes, 0, 13));
        $this->assertTrue($passwords->verify('StrongPassword123', $hash));
        $this->assertFalse($passwords->needsRehash($hash));
        $this->assertTrue($passwords->needsRehash('AAABAgMEBQYHCAkKCwwNDg9GMHn+k+be16c95uEkfENeY3HEm/6lq2QEjx6kaKk5iA=='));
        $this->assertNotSame($hash, $passwords->hash('StrongPassword123'));
    }

    public function test_malformed_payloads_are_rejected_before_derivation(): void
    {
        $passwords = new IdentityPassword;
        $payloads = ['', '***', base64_encode("\x02".str_repeat('x', 60)), base64_encode("\x00".str_repeat('x', 47))];
        foreach ([[3, 100000, 16], [2, 0, 16], [2, 4294967295, 16], [2, 100000, 15], [2, 100000, 4294967295]] as $header) {
            $payloads[] = base64_encode("\x01".pack('NNN', ...$header).str_repeat('x', 48));
        }
        foreach ($payloads as $payload) {
            $this->assertFalse($passwords->verify('anything', $payload));
        }
        $this->assertFalse($passwords->verify('anything', null));
        $this->assertFalse($passwords->verify('anything', password_hash('anything', PASSWORD_BCRYPT)));
    }

    public function test_identity_password_requirements_keep_upper_lower_and_digit(): void
    {
        $passwords = new IdentityPassword;
        $this->assertSame([], $passwords->errors('ValidPassword12'));
        $this->assertCount(3, $passwords->errors('!!!!!!!!!!'));
        $this->assertContains('Passwords must be at least 10 characters.', $passwords->errors('Short1'));
    }
}
