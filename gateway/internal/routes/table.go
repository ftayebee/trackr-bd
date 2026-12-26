// Package routes holds the gateway's host → container map and keeps it in step
// with the control plane's Redis bus.
package routes

import (
	"net"
	"sort"
	"strings"
	"sync"
	"sync/atomic"
)

// Route is one host's entry, as written by the control plane (bus schema 1 or 2).
type Route struct {
	Container  string `json:"container"`
	State      string `json:"state"`
	LimitState string `json:"limit_state"`
	Upstream   string `json:"upstream"`
	V          int64  `json:"v"`

	// Schema 2. TLS is "allow" when the gateway may obtain a certificate for the
	// host; DomainState is "issuing" until the domain's certificate is confirmed.
	TLS         string `json:"tls"`
	DomainState string `json:"domain_state"`

	// Role is "tagging" or "preview" (the container's GTM preview server). Preview
	// traffic is proxied but neither counted for usage nor recorded in the request log.
	Role string `json:"role"`

	// GeoHeaders is the container's GEO headers setting: tell the tagging server the
	// visitor's address and country (X-GEO-*). Never set on preview routes.
	GeoHeaders bool `json:"geo_headers"`
}

// TLSAllowed reports whether the control plane approved certificates for this host.
func (r Route) TLSAllowed() bool { return r.TLS == "allow" }

// Table is read on every request and written only by the Syncer. Readers never
// lock: each write publishes a fresh copy of the map (copy-on-write).
type Table struct {
	current atomic.Pointer[map[string]Route]
	writeMu sync.Mutex
}

func NewTable() *Table { return &Table{} }

// NormalizeHost lower-cases a Host header value and drops any port and trailing dot.
func NormalizeHost(host string) string {
	if h, _, err := net.SplitHostPort(host); err == nil {
		host = h
	}
	return strings.TrimSuffix(strings.ToLower(host), ".")
}

// Lookup finds the route for a Host header value.
func (t *Table) Lookup(host string) (Route, bool) {
	m := t.current.Load()
	if m == nil {
		return Route{}, false
	}
	r, ok := (*m)[NormalizeHost(host)]
	return r, ok
}

// Loaded reports whether a full map has been loaded at least once.
func (t *Table) Loaded() bool { return t.current.Load() != nil }

// Len is the number of hosts currently routed.
func (t *Table) Len() int {
	if m := t.current.Load(); m != nil {
		return len(*m)
	}
	return 0
}

func (t *Table) snapshot() map[string]Route {
	if m := t.current.Load(); m != nil {
		return *m
	}
	return nil
}

func (t *Table) replace(m map[string]Route) {
	t.writeMu.Lock()
	defer t.writeMu.Unlock()
	t.current.Store(&m)
}

func (t *Table) set(host string, r Route) {
	t.mutate(func(m map[string]Route) { m[NormalizeHost(host)] = r })
}

func (t *Table) remove(host string) {
	t.mutate(func(m map[string]Route) { delete(m, NormalizeHost(host)) })
}

func (t *Table) mutate(fn func(map[string]Route)) {
	t.writeMu.Lock()
	defer t.writeMu.Unlock()
	old := t.snapshot()
	next := make(map[string]Route, len(old)+1)
	for k, v := range old {
		next[k] = v
	}
	fn(next)
	t.current.Store(&next)
}

// TLSHosts lists, sorted, the hosts the control plane approved for certificates.
func (t *Table) TLSHosts() []string {
	m := t.snapshot()
	hosts := make([]string, 0, len(m))
	for h, r := range m {
		if r.TLSAllowed() {
			hosts = append(hosts, h)
		}
	}
	sort.Strings(hosts)
	return hosts
}
