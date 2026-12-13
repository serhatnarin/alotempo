<?php

declare(strict_types=1);

namespace App\Platform\Saml;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use OneLogin\Saml2\AuthnRequest;
use OneLogin\Saml2\Constants;
use OneLogin\Saml2\Response;
use OneLogin\Saml2\Settings;

/**
 * SP-initiated SAML 2.0 sign-in through IAM Identity Center for the platform
 * console (ADR-0048). Strict validation: signed assertions, our own request
 * id in InResponseTo, audience, destination and time window, and every
 * assertion id accepted at most once.
 */
final readonly class IdentityCenterSaml
{
    public function __construct(
        private Config $config,
        private ConnectionInterface $db,
    ) {}

    public function isConfigured(): bool
    {
        foreach (['platform.console.host', 'platform.saml.idp.entity_id', 'platform.saml.idp.sso_url', 'platform.saml.idp.certificate'] as $key) {
            $value = $this->config->get($key);
            if (! is_string($value) || $value === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Starts a sign-in: the Identity Center URL to redirect to and the
     * request id the response must answer.
     *
     * @return array{url: string, request_id: string}
     */
    public function startSignIn(): array
    {
        $settings = $this->settings();
        $request = new AuthnRequest($settings);
        $query = http_build_query(['SAMLRequest' => $request->getRequest()]);
        $ssoUrl = $settings->getIdPData()['singleSignOnService']['url'];

        return [
            'url' => $ssoUrl.(str_contains($ssoUrl, '?') ? '&' : '?').$query,
            'request_id' => $request->getId(),
        ];
    }

    /**
     * Validates a posted SAMLResponse for the given request id and returns
     * the signed-in Identity Center user id.
     *
     * @throws SamlRejected when the response is not a valid, fresh answer to our request
     */
    public function completeSignIn(Request $request, string $expectedRequestId): SamlIdentity
    {
        $encoded = $request->input('SAMLResponse');
        if (! is_string($encoded) || $encoded === '' || strlen($encoded) > 262_144) {
            throw new SamlRejected('missing or oversized response');
        }

        // The toolkit reads the current URL from the server variables to
        // check the Destination; make them match this request exactly.
        $_SERVER['REQUEST_URI'] = $request->getRequestUri();
        unset($_SERVER['QUERY_STRING']);

        $response = new Response($this->settings(), $encoded);
        if (! $response->isValid($expectedRequestId)) {
            throw new SamlRejected($response->getError(false) ?? 'invalid response');
        }

        $userId = $response->getNameId();
        $assertionId = $response->getAssertionId();
        $notOnOrAfter = $response->getAssertionNotOnOrAfter();
        if ($userId === null || $userId === '' || $assertionId === null || $assertionId === '') {
            throw new SamlRejected('response lacks a subject or assertion id');
        }
        if ($notOnOrAfter <= now()->getTimestamp()) {
            throw new SamlRejected('response lacks a future validity');
        }

        $this->rememberAssertion($assertionId, CarbonImmutable::createFromTimestampUTC($notOnOrAfter));

        $attributes = $response->getAttributes();
        $name = $attributes['name'][0] ?? null;

        return new SamlIdentity($userId, is_string($name) && $name !== '' ? mb_substr($name, 0, 255) : null);
    }

    public function metadata(): string
    {
        $settings = $this->settings();
        $metadata = $settings->getSPMetadata();
        $errors = $settings->validateMetadata($metadata);
        if ($errors !== []) {
            throw new SamlRejected('invalid service provider metadata: '.implode(', ', $errors));
        }

        return $metadata;
    }

    private function rememberAssertion(string $assertionId, CarbonImmutable $expiresAt): void
    {
        $this->db->table('saml_assertions')->where('expires_at', '<', now())->delete();
        $inserted = $this->db->table('saml_assertions')->insertOrIgnore([
            'id' => $assertionId,
            'expires_at' => $expiresAt,
        ]);
        if ($inserted !== 1) {
            throw new SamlRejected('assertion replayed');
        }
    }

    private function settings(): Settings
    {
        $host = $this->string('platform.console.host');
        $base = "https://{$host}";

        return new Settings([
            'strict' => true,
            'debug' => false,
            'baseurl' => "{$base}/",
            'sp' => [
                'entityId' => "{$base}/saml/metadata",
                'assertionConsumerService' => [
                    'url' => "{$base}/saml/acs",
                    'binding' => Constants::BINDING_HTTP_POST,
                ],
                'NameIDFormat' => Constants::NAMEID_PERSISTENT,
            ],
            'idp' => [
                'entityId' => $this->string('platform.saml.idp.entity_id'),
                'singleSignOnService' => [
                    'url' => $this->string('platform.saml.idp.sso_url'),
                    'binding' => Constants::BINDING_HTTP_REDIRECT,
                ],
                'x509cert' => $this->string('platform.saml.idp.certificate'),
            ],
            'security' => [
                'authnRequestsSigned' => false,
                'wantAssertionsSigned' => true,
                'wantMessagesSigned' => false,
                'wantNameId' => true,
                'wantXMLValidation' => true,
                'rejectUnsolicitedResponsesWithInResponseTo' => true,
                'requestedAuthnContext' => false,
                'signatureAlgorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'digestAlgorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256',
                'destinationStrictlyMatches' => true,
            ],
        ]);
    }

    private function string(string $key): string
    {
        $value = $this->config->get($key);
        if (! is_string($value) || $value === '') {
            throw new SamlRejected("platform console is not configured ({$key})");
        }

        return $value;
    }
}
