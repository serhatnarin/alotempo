// Package config reads call control's settings from the environment.
// Nothing here is a secret: deployed environments authenticate to the
// database with IAM, and DATABASE_PASSWORD exists for local runs only.
package config

import (
	"fmt"
	"net/netip"
	"os"
	"strconv"
	"strings"
	"time"

	"github.com/serhatnarin/alotempo/call-control/internal/store"
)

// Config is the service configuration.
type Config struct {
	ListenAddress    string
	OpsAddress       string
	MediaNodeCIDRs   []netip.Prefix
	EdgeSIPPort      int
	PollInterval     time.Duration
	HandshakeTimeout time.Duration
	DrainTimeout     time.Duration
	Database         store.Config
}

// Load reads and validates the environment.
func Load() (Config, error) {
	var errs []string
	get := func(name string) string {
		v := strings.TrimSpace(os.Getenv(name))
		if v == "" {
			errs = append(errs, name+" is required")
		}
		return v
	}
	optional := func(name, fallback string) string {
		if v := strings.TrimSpace(os.Getenv(name)); v != "" {
			return v
		}
		return fallback
	}
	integer := func(name, fallback string, min, max int) int {
		v, err := strconv.Atoi(optional(name, fallback))
		if err != nil || v < min || v > max {
			errs = append(errs, fmt.Sprintf("%s must be an integer from %d to %d", name, min, max))
		}
		return v
	}
	duration := func(name, fallback string, min, max time.Duration) time.Duration {
		v, err := time.ParseDuration(optional(name, fallback))
		if err != nil || v < min || v > max {
			errs = append(errs, fmt.Sprintf("%s must be a duration from %s to %s", name, min, max))
		}
		return v
	}

	cfg := Config{
		ListenAddress:    get("LISTEN_ADDRESS"),
		OpsAddress:       get("OPS_ADDRESS"),
		EdgeSIPPort:      integer("EDGE_SIP_PORT", "5060", 1, 65535),
		PollInterval:     duration("QUEUE_POLL_INTERVAL", "1s", 100*time.Millisecond, 10*time.Second),
		HandshakeTimeout: duration("HANDSHAKE_TIMEOUT", "5s", time.Second, 30*time.Second),
		DrainTimeout:     duration("DRAIN_TIMEOUT", "2h", time.Second, 12*time.Hour),
		Database: store.Config{
			Host:        get("DATABASE_HOST"),
			Port:        integer("DATABASE_PORT", "5432", 1, 65535),
			Database:    get("DATABASE_NAME"),
			User:        optional("DATABASE_USER", "alotempo_call_control"),
			Password:    os.Getenv("DATABASE_PASSWORD"),
			Region:      optional("AWS_REGION", "eu-central-1"),
			SSLMode:     optional("DATABASE_SSLMODE", "verify-full"),
			SSLRootCert: os.Getenv("DATABASE_SSLROOTCERT"),
			MaxConns:    int32(integer("DATABASE_MAX_CONNECTIONS", "20", 2, 200)),
		},
	}

	switch optional("DATABASE_IAM_AUTH", "true") {
	case "true":
		cfg.Database.IAMAuth = true
		if cfg.Database.Password != "" {
			errs = append(errs, "DATABASE_PASSWORD must be empty with IAM authentication")
		}
	case "false":
		if cfg.Database.Password == "" {
			errs = append(errs, "DATABASE_PASSWORD is required without IAM authentication")
		}
	default:
		errs = append(errs, "DATABASE_IAM_AUTH must be true or false")
	}

	for _, raw := range strings.Split(get("MEDIA_NODE_CIDRS"), ",") {
		raw = strings.TrimSpace(raw)
		if raw == "" {
			continue
		}
		prefix, err := netip.ParsePrefix(raw)
		if err != nil {
			errs = append(errs, fmt.Sprintf("MEDIA_NODE_CIDRS: %q is not a CIDR", raw))
			continue
		}
		cfg.MediaNodeCIDRs = append(cfg.MediaNodeCIDRs, prefix.Masked())
	}

	if len(errs) > 0 {
		return Config{}, fmt.Errorf("config: %s", strings.Join(errs, "; "))
	}
	return cfg, nil
}
