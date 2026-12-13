<?php

declare(strict_types=1);

namespace App\Database;

use Aws\Credentials\CredentialProvider;
use Aws\Rds\AuthTokenGenerator;
use Illuminate\Database\Connectors\PostgresConnector;
use PDO;

/**
 * Signs in to RDS PostgreSQL with a short-lived IAM authentication token
 * instead of a stored password (ADR-0036). The token is a SigV4 signature
 * computed locally from the task role's credentials, valid for 15 minutes
 * and only for new connections, so no database password exists anywhere.
 * Connections without `iam_auth` (local development, CI) are unchanged.
 */
final class IamPostgresConnector extends PostgresConnector
{
    private ?AuthTokenGenerator $generator = null;

    /** @param  array<string, mixed>  $config */
    public function connect(array $config): PDO
    {
        if (($config['iam_auth'] ?? false) === true) {
            $config['password'] = $this->authenticationToken($config);
        }

        return parent::connect($config);
    }

    /** @param  array<string, mixed>  $config */
    public function authenticationToken(array $config): string
    {
        $host = $config['host'] ?? null;
        $port = $config['port'] ?? 5432;
        $username = $config['username'] ?? null;
        $region = getenv('AWS_REGION');

        if (! is_string($host) || ! is_string($username) || ! is_string($region) || $region === '' || ! is_scalar($port)) {
            throw new \LogicException('IAM database authentication needs host, port, username and AWS_REGION.');
        }

        $this->generator ??= new AuthTokenGenerator(CredentialProvider::defaultProvider());

        return $this->generator->createToken("{$host}:{$port}", $region, $username);
    }
}
