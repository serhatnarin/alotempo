<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Carbon\CarbonImmutable;
use DOMDocument;
use OpenSSLAsymmetricKey;
use RobRichards\XMLSecLibs\XMLSecurityDSig;
use RobRichards\XMLSecLibs\XMLSecurityKey;
use RuntimeException;

/**
 * A stand-in for IAM Identity Center in tests (ADR-0048): a throw-away RSA
 * key and self-signed certificate made per test run, and SAML responses
 * signed with them. Nothing here is ever a real credential.
 */
final class FakeIdentityCenter
{
    public const string ENTITY_ID = 'https://portal.sso.eu-central-1.amazonaws.com/saml/assertion/test';

    public const string SSO_URL = 'https://portal.sso.eu-central-1.amazonaws.com/saml/assertion/test-sso';

    private static ?self $instance = null;

    private function __construct(
        public readonly OpenSSLAsymmetricKey $key,
        public readonly string $certificate,
    ) {}

    public static function instance(): self
    {
        if (self::$instance === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $csr = openssl_csr_new(['commonName' => 'fake-identity-center'], $key, ['digest_alg' => 'sha256']);
            $x509 = is_bool($csr) ? false : openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
            if ($x509 === false || ! openssl_x509_export($x509, $pem)) {
                throw new RuntimeException('Could not create the test signing certificate.');
            }
            self::$instance = new self($key, $pem);
        }

        return self::$instance;
    }

    /** The certificate body as the console configuration takes it. */
    public function certificateBody(): string
    {
        return preg_replace('/-----[A-Z ]+-----|\s+/', '', $this->certificate) ?? '';
    }

    /**
     * A base64 SAMLResponse whose assertion is signed by this fake IdP.
     *
     * @param  array{assertion_id?: string, audience?: string, destination?: string, not_on_or_after?: CarbonImmutable, sign?: bool, signing_key?: OpenSSLAsymmetricKey, name?: string}  $options
     */
    public function response(string $consoleHost, string $inResponseTo, string $userId, array $options = []): string
    {
        $now = CarbonImmutable::now('UTC');
        $issueInstant = $now->format('Y-m-d\TH:i:s\Z');
        $notOnOrAfter = ($options['not_on_or_after'] ?? $now->addMinutes(5))->format('Y-m-d\TH:i:s\Z');
        $assertionId = $options['assertion_id'] ?? '_a'.bin2hex(random_bytes(16));
        $acs = $options['destination'] ?? "https://{$consoleHost}/saml/acs";
        $audience = $options['audience'] ?? "https://{$consoleHost}/saml/metadata";
        $name = htmlspecialchars($options['name'] ?? 'Test Staff', ENT_XML1);
        $idp = self::ENTITY_ID;

        $xml = <<<XML
            <samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_r{$assertionId}" Version="2.0" IssueInstant="{$issueInstant}" Destination="{$acs}" InResponseTo="{$inResponseTo}">
              <saml:Issuer>{$idp}</saml:Issuer>
              <samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>
              <saml:Assertion ID="{$assertionId}" Version="2.0" IssueInstant="{$issueInstant}">
                <saml:Issuer>{$idp}</saml:Issuer>
                <saml:Subject>
                  <saml:NameID Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">{$userId}</saml:NameID>
                  <saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer">
                    <saml:SubjectConfirmationData NotOnOrAfter="{$notOnOrAfter}" Recipient="{$acs}" InResponseTo="{$inResponseTo}"/>
                  </saml:SubjectConfirmation>
                </saml:Subject>
                <saml:Conditions NotBefore="{$issueInstant}" NotOnOrAfter="{$notOnOrAfter}">
                  <saml:AudienceRestriction><saml:Audience>{$audience}</saml:Audience></saml:AudienceRestriction>
                </saml:Conditions>
                <saml:AuthnStatement AuthnInstant="{$issueInstant}" SessionIndex="_s{$assertionId}">
                  <saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef></saml:AuthnContext>
                </saml:AuthnStatement>
                <saml:AttributeStatement>
                  <saml:Attribute Name="name"><saml:AttributeValue>{$name}</saml:AttributeValue></saml:Attribute>
                </saml:AttributeStatement>
              </saml:Assertion>
            </samlp:Response>
            XML;

        $document = new DOMDocument;
        $document->loadXML($xml);

        if ($options['sign'] ?? true) {
            $assertion = $document->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Assertion')->item(0);
            $issuer = $assertion?->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion', 'Issuer')->item(0);
            if ($assertion === null || $issuer === null) {
                throw new RuntimeException('Malformed test assertion.');
            }

            $signingKey = $options['signing_key'] ?? $this->key;
            if (! openssl_pkey_export($signingKey, $privatePem)) {
                throw new RuntimeException('Could not export the test key.');
            }
            $key = new XMLSecurityKey(XMLSecurityKey::RSA_SHA256, ['type' => 'private']);
            $key->loadKey($privatePem);

            $signature = new XMLSecurityDSig;
            $signature->setCanonicalMethod(XMLSecurityDSig::EXC_C14N);
            $signature->addReference($assertion, XMLSecurityDSig::SHA256, ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', XMLSecurityDSig::EXC_C14N], ['id_name' => 'ID', 'overwrite' => false]);
            $signature->sign($key);
            $signature->add509Cert($this->certificate);
            $signature->insertSignature($assertion, $issuer->nextSibling);
        }

        return base64_encode((string) $document->saveXML());
    }
}
