// Package edge publishes the gateway's TLS hosts as dynamic configuration for an edge
// proxy that owns ports 80/443 on a shared server.
//
// Traefik (HTTP provider) polls TraefikHandler and gets one TCP router per approved
// host: TLS for that SNI passes through untouched to the gateway, which obtains the
// certificate itself. Customer domains are arbitrary hostnames, so they cannot be
// matched by a static rule; this list follows the control plane's approvals instead.
package edge

import (
	"encoding/json"
	"errors"
	"fmt"
	"hash/fnv"
	"net/http"
	"strings"
)

// Hosts is the read side of routes.Table this package needs.
type Hosts interface {
	Loaded() bool
	TLSHosts() []string
}

// TraefikOptions describes where Traefik should send matching connections.
type TraefikOptions struct {
	EntryPoint string   // e.g. "websecure"
	Address    string   // the gateway's TLS listener as Traefik reaches it, e.g. "127.0.0.1:18743"
	Skip       []string // host suffixes routed by a static rule already (e.g. ".trk.trackr.bd")

	// ProxyProtocol makes Traefik send the visitor's address in a PROXY v2 header. The
	// gateway must already trust Traefik as a peer, or it refuses every connection.
	ProxyProtocol bool
	// StaticRule, when set, is the rule of one more router, for the built-in hosts that
	// Skip leaves out. See CheckStaticRule.
	StaticRule string
}

const (
	serviceName      = "trackr-gateway-tls"
	transportName    = "trackr-proxy"
	staticRouterName = "trackr-static"

	// customHostPriority ranks a customer domain's router above any rule Traefik sorts by
	// its default, the rule's length. Without it a longer rule from another stack on the
	// same Traefik (a wildcard for the customer's parent domain) takes the connection, and
	// the gateway never sees the handshake that issues the certificate. An approved host
	// is an exact name whose DNS the control plane verified, so it is the most specific match.
	customHostPriority = 100000
)

// CheckStaticRule validates GW_TRAEFIK_STATIC_RULE. Empty means no static router.
func CheckStaticRule(rule string) error {
	if rule == "" {
		return nil
	}
	if !strings.HasPrefix(rule, "HostSNI") {
		return errors.New("GW_TRAEFIK_STATIC_RULE must start with HostSNI (a Traefik TCP rule)")
	}
	if strings.ContainsAny(rule, "\r\n") {
		return errors.New("GW_TRAEFIK_STATIC_RULE must be a single line")
	}
	return nil
}

// TraefikHandler serves Traefik's dynamic configuration (JSON). Until the route map is
// loaded it answers 503, so Traefik keeps its previous configuration instead of
// dropping every customer domain while the gateway starts.
func TraefikHandler(h Hosts, opt TraefikOptions) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !h.Loaded() {
			http.Error(w, "routes not loaded", http.StatusServiceUnavailable)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(TraefikConfig(h.TLSHosts(), opt))
	})
}

// TraefikConfig builds the configuration for the given hosts.
func TraefikConfig(hosts []string, opt TraefikOptions) map[string]any {
	router := func(rule string) map[string]any {
		return map[string]any{
			"rule":        rule,
			"entryPoints": []string{opt.EntryPoint},
			"service":     serviceName,
			"tls":         map[string]any{"passthrough": true},
		}
	}
	routers := map[string]any{}
	for _, host := range hosts {
		if skipped(host, opt.Skip) || !validHost(host) {
			continue
		}
		r := router(fmt.Sprintf("HostSNI(`%s`)", host))
		r["priority"] = customHostPriority
		routers[routerName(host)] = r
	}
	if opt.StaticRule != "" {
		routers[staticRouterName] = router(opt.StaticRule)
	}

	balancer := map[string]any{"servers": []map[string]string{{"address": opt.Address}}}
	tcp := map[string]any{
		"services": map[string]any{serviceName: map[string]any{"loadBalancer": balancer}},
	}
	if opt.ProxyProtocol {
		balancer["serversTransport"] = transportName
		tcp["serversTransports"] = map[string]any{
			transportName: map[string]any{"proxyProtocol": map[string]any{"version": 2}},
		}
	}
	// Traefik rejects an empty "routers" object ("cannot be a standalone element").
	if len(routers) > 0 {
		tcp["routers"] = routers
	}
	return map[string]any{"tcp": tcp}
}

func routerName(host string) string {
	f := fnv.New64a()
	_, _ = f.Write([]byte(host))
	return fmt.Sprintf("trackr-%016x", f.Sum64())
}

func skipped(host string, suffixes []string) bool {
	for _, s := range suffixes {
		if s != "" && strings.HasSuffix(host, s) {
			return true
		}
	}
	return false
}

// validHost keeps anything that could break out of a Traefik rule out of it.
func validHost(host string) bool {
	if host == "" || len(host) > 253 {
		return false
	}
	for _, c := range host {
		if !(c >= 'a' && c <= 'z' || c >= '0' && c <= '9' || c == '-' || c == '.') {
			return false
		}
	}
	return true
}
