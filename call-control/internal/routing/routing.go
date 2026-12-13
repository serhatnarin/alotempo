// Package routing holds call control's pure routing rules: number
// normalisation, agent identity from the edge, the outbound allow-list and
// the dial strings handed to FreeSWITCH (ADR-0041, ADR-0042).
package routing

import (
	"fmt"
	"regexp"
	"strings"
)

var (
	e164Pattern = regexp.MustCompile(`^\+[1-9][0-9]{1,14}$`)
	uuidPattern = regexp.MustCompile(`^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$`)
	ipv4Pattern = regexp.MustCompile(`^[0-9]{1,3}(\.[0-9]{1,3}){3}$`)
)

// IsE164 reports whether s is a number in E.164 form (+ and 2-15 digits).
func IsE164(s string) bool { return e164Pattern.MatchString(s) }

// NormalizeE164 extracts an E.164 number from a request URI user or caller
// ID: "+441632960001" and "sip:+441632960001@carrier;user=phone" both give
// "+441632960001". Anything without the leading "+" (national formats,
// bare digits, short codes, anonymous) returns ok=false: whether bare
// digits are international depends on the carrier, so the edge must
// present E.164 and call control never guesses a country.
func NormalizeE164(raw string) (string, bool) {
	s := strings.TrimSpace(raw)
	s = strings.TrimPrefix(s, "sip:")
	s = strings.TrimPrefix(s, "tel:")
	if at := strings.IndexByte(s, '@'); at >= 0 {
		s = s[:at]
	}
	if semi := strings.IndexByte(s, ';'); semi >= 0 {
		s = s[:semi]
	}
	if IsE164(s) {
		return s, true
	}
	return "", false
}

// AgentFromEdgeHeader extracts the agent's user id from the
// X-Alotempo-Agent header the edge adds to browser calls. The edge sets
// it from the verified SIP credential ("<expiry>:<user id>", ADR-0041)
// and strips any copy a browser sends, so it is trusted here.
func AgentFromEdgeHeader(value string) (string, bool) {
	_, userID, ok := strings.Cut(value, ":")
	if !ok || !uuidPattern.MatchString(userID) {
		return "", false
	}
	return userID, true
}

// DestinationAllowed reports whether an E.164 destination starts with one
// of the tenant's allowed prefixes. An empty list allows nothing.
func DestinationAllowed(destination string, prefixes []string) bool {
	if !IsE164(destination) {
		return false
	}
	for _, prefix := range prefixes {
		if prefix != "" && strings.HasPrefix(destination, prefix) {
			return true
		}
	}
	return false
}

// MinCarrierRouteSet is the first Kamailio dispatcher set reserved for
// carriers (DS_CARRIER_MIN in kamailio.cfg).
const MinCarrierRouteSet = 100

// AgentDialString builds the bridge target that rings an agent's browser
// through the edge node at edgeIP (which looks the agent up in its
// replicated registrations).
func AgentDialString(edgeIP string, edgePort int, userID string, ringSeconds int, callerE164 string) (string, error) {
	if !ipv4Pattern.MatchString(edgeIP) || edgePort <= 0 || edgePort > 65535 {
		return "", fmt.Errorf("routing: invalid edge address")
	}
	if !uuidPattern.MatchString(userID) {
		return "", fmt.Errorf("routing: invalid agent id")
	}
	if ringSeconds < 5 || ringSeconds > 120 {
		return "", fmt.Errorf("routing: ring timeout out of range")
	}
	vars := []string{
		"sip_h_X-Alotempo-Target=agent",
		fmt.Sprintf("leg_timeout=%d", ringSeconds),
		"ignore_early_media=true",
	}
	if callerE164 != "" {
		if !IsE164(callerE164) {
			return "", fmt.Errorf("routing: invalid caller number")
		}
		vars = append(vars, "origination_caller_id_number="+callerE164)
	}
	return fmt.Sprintf("{%s}sofia/edge/sip:%s@%s:%d;transport=tcp", strings.Join(vars, ","), userID, edgeIP, edgePort), nil
}

// CarrierDialString builds the bridge target that sends a call to the
// carriers of a route set through the edge node at edgeIP.
func CarrierDialString(edgeIP string, edgePort int, routeSet int, destinationE164, callerIDE164 string) (string, error) {
	if !ipv4Pattern.MatchString(edgeIP) || edgePort <= 0 || edgePort > 65535 {
		return "", fmt.Errorf("routing: invalid edge address")
	}
	if routeSet < MinCarrierRouteSet {
		return "", fmt.Errorf("routing: invalid carrier route set")
	}
	if !IsE164(destinationE164) || !IsE164(callerIDE164) {
		return "", fmt.Errorf("routing: numbers must be E.164")
	}
	vars := []string{
		"sip_h_X-Alotempo-Target=carrier",
		fmt.Sprintf("sip_h_X-Alotempo-Route-Set=%d", routeSet),
		"origination_caller_id_number=" + callerIDE164,
		"effective_caller_id_number=" + callerIDE164,
	}
	return fmt.Sprintf("{%s}sofia/edge/sip:%s@%s:%d;transport=tcp", strings.Join(vars, ","), destinationE164, edgeIP, edgePort), nil
}
