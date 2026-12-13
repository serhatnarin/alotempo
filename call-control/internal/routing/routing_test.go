package routing

import (
	"strings"
	"testing"
)

func TestNormalizeE164(t *testing.T) {
	cases := map[string]string{
		"+441632960001":                         "+441632960001",
		" +905321234567 ":                       "+905321234567",
		"sip:+18436338875@carrier.example":      "+18436338875",
		"tel:+34911234567;phone-context=x":      "+34911234567",
		"sip:+971501234567@10.0.0.1;user=phone": "+971501234567",
	}
	for raw, want := range cases {
		got, ok := NormalizeE164(raw)
		if !ok || got != want {
			t.Errorf("NormalizeE164(%q) = %q, %v; want %q", raw, got, ok, want)
		}
	}
	for _, raw := range []string{"", "anonymous", "05321234567", "5321234567", "18436338875", "+0441632960001", "+1", "+12345678901234567", "+44 1632 960001", "112"} {
		if got, ok := NormalizeE164(raw); ok {
			t.Errorf("NormalizeE164(%q) = %q; want rejection", raw, got)
		}
	}
}

func TestAgentFromEdgeHeader(t *testing.T) {
	id, ok := AgentFromEdgeHeader("1797200000:0194a3b2-7c1d-7e00-8000-000000000001")
	if !ok || id != "0194a3b2-7c1d-7e00-8000-000000000001" {
		t.Fatalf("got %q, %v", id, ok)
	}
	for _, bad := range []string{"", "0194a3b2-7c1d-7e00-8000-000000000001", "1797200000:not-a-uuid", "1797200000:0194A3B2-7C1D-7E00-8000-000000000001x"} {
		if _, ok := AgentFromEdgeHeader(bad); ok {
			t.Errorf("accepted %q", bad)
		}
	}
}

func TestDestinationAllowed(t *testing.T) {
	prefixes := []string{"+90", "+3491"}
	if !DestinationAllowed("+905321234567", prefixes) || !DestinationAllowed("+34911234567", prefixes) {
		t.Fatal("allowed destination refused")
	}
	for _, d := range []string{"+34611234567", "+882123456", "905321234567"} {
		if DestinationAllowed(d, prefixes) {
			t.Errorf("%q allowed", d)
		}
	}
	if DestinationAllowed("+905321234567", nil) {
		t.Fatal("empty allow-list allowed a call")
	}
}

func TestAgentDialString(t *testing.T) {
	got, err := AgentDialString("10.20.1.5", 5060, "0194a3b2-7c1d-7e00-8000-000000000001", 20, "+441632960001")
	if err != nil {
		t.Fatal(err)
	}
	want := "{sip_h_X-Alotempo-Target=agent,leg_timeout=20,ignore_early_media=true,origination_caller_id_number=+441632960001}sofia/edge/sip:0194a3b2-7c1d-7e00-8000-000000000001@10.20.1.5:5060;transport=tcp"
	if got != want {
		t.Fatalf("got  %s\nwant %s", got, want)
	}
	if _, err := AgentDialString("10.20.1.5", 5060, "x}sofia/external/sip:attacker", 20, ""); err == nil {
		t.Fatal("unsafe agent id accepted")
	}
	if _, err := AgentDialString("edge.example", 5060, "0194a3b2-7c1d-7e00-8000-000000000001", 20, ""); err == nil {
		t.Fatal("host name accepted as edge address")
	}
	if _, err := AgentDialString("10.20.1.5", 5060, "0194a3b2-7c1d-7e00-8000-000000000001", 20, "anonymous,x=y"); err == nil {
		t.Fatal("unsafe caller number accepted")
	}
}

func TestCarrierDialString(t *testing.T) {
	got, err := CarrierDialString("10.20.1.5", 5060, 100, "+905321234567", "+441632960001")
	if err != nil {
		t.Fatal(err)
	}
	if !strings.HasPrefix(got, "{sip_h_X-Alotempo-Target=carrier,sip_h_X-Alotempo-Route-Set=100,") ||
		!strings.HasSuffix(got, "}sofia/edge/sip:+905321234567@10.20.1.5:5060;transport=tcp") {
		t.Fatalf("unexpected dial string %s", got)
	}
	if _, err := CarrierDialString("10.20.1.5", 5060, 1, "+905321234567", "+441632960001"); err == nil {
		t.Fatal("media dispatcher set accepted as carrier route set")
	}
	if _, err := CarrierDialString("10.20.1.5", 5060, 100, "+90532,x", "+441632960001"); err == nil {
		t.Fatal("unsafe destination accepted")
	}
}
