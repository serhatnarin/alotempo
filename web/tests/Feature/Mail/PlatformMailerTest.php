<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use Illuminate\Mail\Transport\SesV2Transport;
use Illuminate\Support\Facades\Mail;
use ReflectionProperty;
use Tests\TestCase;

/** Deployed environments send through SES with the platform configuration set (ADR-0040). */
final class PlatformMailerTest extends TestCase
{
    public function test_the_ses_mailer_uses_the_task_role_region_and_configuration_set(): void
    {
        config([
            'services.ses.region' => 'eu-central-1',
            'services.ses.key' => null,
            'services.ses.secret' => null,
            'services.ses.options' => ['ConfigurationSetName' => 'alotempo-test-platform'],
        ]);

        $transport = Mail::mailer('ses-v2')->getSymfonyTransport();

        $this->assertInstanceOf(SesV2Transport::class, $transport);
        $this->assertSame(['ConfigurationSetName' => 'alotempo-test-platform'], (new ReflectionProperty($transport, 'options'))->getValue($transport));
        $this->assertSame('eu-central-1', $transport->ses()->getRegion());
    }
}
