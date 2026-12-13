package store

import (
	"context"
	"fmt"
	"net"
	"strconv"
	"time"

	awsconfig "github.com/aws/aws-sdk-go-v2/config"
	"github.com/aws/aws-sdk-go-v2/feature/rds/auth"
	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

// Config describes the database connection.
type Config struct {
	Host     string
	Port     int
	Database string
	User     string
	// Password is for local development and CI only. Deployed
	// environments use IAM authentication and have no password.
	Password string
	IAMAuth  bool
	Region   string
	// SSLMode is passed to libpq semantics ("verify-full" in AWS).
	SSLMode     string
	SSLRootCert string
	MaxConns    int32
}

// Connect opens the pool. With IAM authentication every new connection
// signs a fresh 15-minute token, so no credential is stored anywhere.
func Connect(ctx context.Context, cfg Config) (*pgxpool.Pool, error) {
	dsn := fmt.Sprintf("host=%s port=%d dbname=%s user=%s sslmode=%s application_name=call-control",
		cfg.Host, cfg.Port, cfg.Database, cfg.User, cfg.SSLMode)
	if cfg.SSLRootCert != "" {
		dsn += " sslrootcert=" + cfg.SSLRootCert
	}
	poolConfig, err := pgxpool.ParseConfig(dsn)
	if err != nil {
		return nil, fmt.Errorf("store: config: %w", err)
	}
	poolConfig.MaxConns = cfg.MaxConns
	poolConfig.MaxConnLifetime = 10 * time.Minute
	poolConfig.ConnConfig.ConnectTimeout = 5 * time.Second
	// The tenant is bound per transaction (set_config ..., true); make
	// sure no session-level binding can survive on a pooled connection.
	poolConfig.AfterRelease = func(conn *pgx.Conn) bool {
		var tenant *string
		err := conn.QueryRow(context.Background(), "SELECT NULLIF(current_setting('app.tenant_id', true), '')").Scan(&tenant)
		return err == nil && tenant == nil
	}

	if cfg.IAMAuth {
		awsCfg, err := awsconfig.LoadDefaultConfig(ctx, awsconfig.WithRegion(cfg.Region))
		if err != nil {
			return nil, fmt.Errorf("store: aws config: %w", err)
		}
		endpoint := net.JoinHostPort(cfg.Host, strconv.Itoa(cfg.Port))
		poolConfig.BeforeConnect = func(ctx context.Context, conn *pgx.ConnConfig) error {
			token, err := auth.BuildAuthToken(ctx, endpoint, cfg.Region, cfg.User, awsCfg.Credentials)
			if err != nil {
				return fmt.Errorf("store: iam token: %w", err)
			}
			conn.Password = token
			return nil
		}
	} else {
		poolConfig.ConnConfig.Password = cfg.Password
	}

	pool, err := pgxpool.NewWithConfig(ctx, poolConfig)
	if err != nil {
		return nil, fmt.Errorf("store: connect: %w", err)
	}
	return pool, nil
}
