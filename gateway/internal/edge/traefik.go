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
}

const serviceName = "trackr-gateway-tls"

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
	routers := map[string]any{}
	for _, host := range hosts {
		if skipped(host, opt.Skip) || !validHost(host) {
			continue
		}
		routers[routerName(host)] = map[string]any{
			"rule":        fmt.Sprintf("HostSNI(`%s`)", host),
			"entryPoints": []string{opt.EntryPoint},
			"service":     serviceName,
			"tls":         map[string]any{"passthrough": true},
		}
	}
	tcp := map[string]any{
		"services": map[string]any{serviceName: map[string]any{
			"loadBalancer": map[string]any{"servers": []map[string]string{{"address": opt.Address}}},
		}},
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
