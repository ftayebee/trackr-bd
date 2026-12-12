// Package ask answers a TLS-terminating edge proxy (Caddy's on_demand_tls "ask")
// whether the control plane has approved a certificate for a host.
//
// In production the gateway can sit behind a shared edge that owns ports 80/443.
// The edge obtains certificates on demand and must only do so for hosts Trackr
// routes with tls=allow; otherwise anyone could point a domain at the server and
// make it order certificates.
package ask

import (
	"net/http"

	"trackr/gateway/internal/routes"
)

// Lookuper is the read side of routes.Table.
type Lookuper interface {
	Lookup(host string) (routes.Route, bool)
}

// Handler serves GET /?domain=<host>: 200 when the host is routed with tls=allow,
// 404 when it is unknown or not approved, 400 when the parameter is missing.
// Caddy treats any non-2xx answer as "do not issue".
func Handler(t Lookuper) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodGet {
			w.Header().Set("Allow", http.MethodGet)
			http.Error(w, "method not allowed", http.StatusMethodNotAllowed)
			return
		}
		host := r.URL.Query().Get("domain")
		if host == "" {
			http.Error(w, "domain is required", http.StatusBadRequest)
			return
		}
		if route, ok := t.Lookup(host); ok && route.TLSAllowed() {
			w.WriteHeader(http.StatusOK)
			return
		}
		http.Error(w, "not approved", http.StatusNotFound)
	})
}
