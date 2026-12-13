<?php

declare(strict_types=1);

namespace Tests\Unit\Database;

use App\Database\IamPostgresConnector;
use LogicException;
use PHPUnit\Framework\TestCase;

final class IamPostgresConnectorTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (['AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_SESSION_TOKEN', 'AWS_REGION'] as $name) {
            $this->saved[$name] = getenv($name);
        }
        // Syntactically valid, non-functional example credentials.
        putenv('AWS_ACCESS_KEY_ID=AKIAIOSFODNN7EXAMPLE');
        putenv('AWS_SECRET_ACCESS_KEY=wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
        putenv('AWS_SESSION_TOKEN');
        putenv('AWS_REGION=eu-central-1');
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function test_it_signs_a_connect_token_for_the_database_user(): void
    {
        $token = (new IamPostgresConnector)->authenticationToken([
            'host' => 'db.example.internal',
            'port' => 5432,
            'username' => 'alotempo_app',
        ]);

        $this->assertStringStartsWith('db.example.internal:5432/?', $token);
        $this->assertStringContainsString('Action=connect', $token);
        $this->assertStringContainsString('DBUser=alotempo_app', $token);
        $this->assertStringContainsString('X-Amz-Expires=900', $token);
        $this->assertStringContainsString('X-Amz-Signature=', $token);
    }

    public function test_it_refuses_to_sign_without_a_region(): void
    {
        putenv('AWS_REGION');

        $this->expectException(LogicException::class);
        (new IamPostgresConnector)->authenticationToken(['host' => 'db', 'port' => 5432, 'username' => 'alotempo_app']);
    }
}
