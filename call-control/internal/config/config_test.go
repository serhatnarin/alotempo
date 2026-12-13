package config

import (
	"strings"
	"testing"
)

func setBase(t *testing.T) {
	t.Setenv("LISTEN_ADDRESS", "10.20.1.10:8084")
	t.Setenv("OPS_ADDRESS", "10.20.1.10:9102")
	t.Setenv("MEDIA_NODE_CIDRS", "10.20.10.0/24, 10.20.11.0/24")
	t.Setenv("DATABASE_HOST", "db.internal")
	t.Setenv("DATABASE_NAME", "alotempo")
}

func TestDefaultsUseIAMAndVerifiedTLS(t *testing.T) {
	setBase(t)
	cfg, err := Load()
	if err != nil {
		t.Fatal(err)
	}
	if !cfg.Database.IAMAuth || cfg.Database.SSLMode != "verify-full" || cfg.Database.User != "alotempo_call_control" {
		t.Errorf("database = %+v", cfg.Database)
	}
	if len(cfg.MediaNodeCIDRs) != 2 || cfg.EdgeSIPPort != 5060 {
		t.Errorf("cfg = %+v", cfg)
	}
}

func TestPasswordIsRefusedWithIAM(t *testing.T) {
	setBase(t)
	t.Setenv("DATABASE_PASSWORD", "x")
	if _, err := Load(); err == nil || !strings.Contains(err.Error(), "must be empty") {
		t.Fatalf("err = %v", err)
	}
}

func TestMissingAndInvalidSettingsAreAllReported(t *testing.T) {
	setBase(t)
	t.Setenv("LISTEN_ADDRESS", "")
	t.Setenv("MEDIA_NODE_CIDRS", "10.20.10.0/24,not-a-cidr")
	t.Setenv("QUEUE_POLL_INTERVAL", "1h")
	_, err := Load()
	if err == nil {
		t.Fatal("invalid config accepted")
	}
	for _, want := range []string{"LISTEN_ADDRESS", "not-a-cidr", "QUEUE_POLL_INTERVAL"} {
		if !strings.Contains(err.Error(), want) {
			t.Errorf("error %q does not mention %s", err, want)
		}
	}
}
