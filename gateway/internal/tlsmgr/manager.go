// Package tlsmgr gives the gateway on-demand TLS: certmagic obtains a certificate the
// first time a client asks for an approved host, stores it in Redis (shared by every
// gateway), and renews it. Results go to gw:certs for the control plane to read.
package tlsmgr

import (
	"context"
	"crypto/tls"
	"crypto/x509"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"log/slog"
	"net"
	"net/http"
	"os"
	"regexp"
	"strings"
	"sync"
	"sync/atomic"
	"time"

	"github.com/caddyserver/certmagic"
	"github.com/redis/go-redis/v9"
	"go.uber.org/zap"

	"trackr/gateway/internal/routes"
	"trackr/gateway/internal/tlsstore"
)

// KeyCerts is the Redis hash of issuance results: host -> Status JSON.
const KeyCerts = "gw:certs"

const (
	throttleBase = 2 * time.Minute
	throttleMax  = time.Hour
)

// Lookuper is the read side of routes.Table.
type Lookuper interface {
	Lookup(host string) (routes.Route, bool)
	Loaded() bool
}

type Config struct {
	Directory       string // ACME directory URL
	DirectoryCAFile string // PEM of the CA that signs the directory's TLS certificate ("" = system roots)
	Email           string
	// TLSALPNOnly proves domain control on the TLS port only (TLS-ALPN-01). Use it when
	// port 80 does not reach the gateway, e.g. behind an edge that redirects HTTP to HTTPS
	// and passes HTTPS through untouched.
	TLSALPNOnly bool
	Store       *tlsstore.Store
	Redis       *redis.Client
	Table       Lookuper
	Log         *slog.Logger
	Now         func() time.Time
}

// Certificate is the certificate currently served for a host.
type Certificate struct {
	Issuer   string `json:"issuer"`
	NotAfter string `json:"not_after"`
	Serial   string `json:"serial"`
}

// Attempt is the latest issuance or renewal result.
type Attempt struct {
	OK      bool   `json:"ok"`
	Renewal bool   `json:"renewal"`
	Error   string `json:"error,omitempty"`
	At      string `json:"at"`
}

// Status is one gw:certs entry. Current stays set when a renewal fails.
type Status struct {
	Current     *Certificate `json:"current"`
	LastAttempt Attempt      `json:"last_attempt"`
}

type throttle struct {
	failures int
	until    time.Time
	routeV   int64 // the route version the failures happened under
}

type Manager struct {
	cfg   Config
	roots *x509.CertPool

	active atomic.Pointer[instance]

	mu        sync.Mutex
	throttled map[string]throttle
}

// instance is one certmagic cache + config + issuer; Reset swaps in a fresh one.
type instance struct {
	cache  *certmagic.Cache
	config *certmagic.Config
	issuer *certmagic.ACMEIssuer
}

func New(c Config) (*Manager, error) {
	if c.Directory == "" || c.Store == nil || c.Redis == nil || c.Table == nil || c.Log == nil {
		return nil, errors.New("tlsmgr: Directory, Store, Redis, Table and Log are required")
	}
	if c.Now == nil {
		c.Now = time.Now
	}
	m := &Manager{cfg: c, throttled: map[string]throttle{}}
	if c.DirectoryCAFile != "" {
		pemBytes, err := os.ReadFile(c.DirectoryCAFile)
		if err != nil {
			return nil, fmt.Errorf("tlsmgr: read %s: %w", c.DirectoryCAFile, err)
		}
		m.roots = x509.NewCertPool()
		if !m.roots.AppendCertsFromPEM(pemBytes) {
			return nil, fmt.Errorf("tlsmgr: no certificates in %s", c.DirectoryCAFile)
		}
	}
	m.active.Store(m.newInstance())
	return m, nil
}

func (m *Manager) newInstance() *instance {
	inst := &instance{}
	inst.cache = certmagic.NewCache(certmagic.CacheOptions{
		GetConfigForCert: func(certmagic.Certificate) (*certmagic.Config, error) { return inst.config, nil },
		Logger:           zap.NewNop(),
	})
	inst.config = certmagic.New(inst.cache, certmagic.Config{
		Storage:  m.cfg.Store,
		OnDemand: &certmagic.OnDemandConfig{DecisionFunc: m.Decide},
		OnEvent:  m.OnEvent,
		Logger:   zap.NewNop(),
	})
	inst.issuer = certmagic.NewACMEIssuer(inst.config, certmagic.ACMEIssuer{
		CA:                   m.cfg.Directory,
		TestCA:               m.cfg.Directory,
		Email:                m.cfg.Email,
		Agreed:               true,
		TrustedRoots:         m.roots,
		DisableHTTPChallenge: m.cfg.TLSALPNOnly,
		Logger:               zap.NewNop(),
	})
	inst.config.Issuers = []certmagic.Issuer{inst.issuer}
	return inst
}

// Decide is the on-demand gate: a certificate only for a host in the loaded map with
// tls=allow that is not throttled after a failure. IP addresses never qualify.
// Failures keep counting across route versions, so automatic retries back off further.
func (m *Manager) Decide(_ context.Context, name string) error {
	host := routes.NormalizeHost(name)
	if net.ParseIP(host) != nil || net.ParseIP(strings.Trim(name, "[]")) != nil {
		return fmt.Errorf("no certificates for IP addresses")
	}
	if !m.cfg.Table.Loaded() {
		return errors.New("route map not loaded yet")
	}
	route, ok := m.cfg.Table.Lookup(host)
	if !ok || !route.TLSAllowed() {
		return fmt.Errorf("%s is not approved for a certificate", host)
	}
	m.mu.Lock()
	t, isThrottled := m.throttled[host]
	m.mu.Unlock()
	// The throttle only holds back new orders. certmagic also asks before an on-demand
	// renewal and drops the cached certificate if refused, so a host that still has a
	// valid certificate is always allowed: it keeps being served while certmagic retries.
	// A newer route version means the API re-approved the host (for example after the
	// customer fixed DNS and pressed "Check now"), so the old attempt's throttle lapses.
	if isThrottled && t.routeV == route.V && m.cfg.Now().Before(t.until) && !m.hasValidCertificate(host) {
		return fmt.Errorf("%s is throttled until %s after a failed attempt", host, t.until.Format(time.RFC3339))
	}
	return nil
}

// hasValidCertificate reports whether certmagic's cache holds an unexpired certificate for host.
func (m *Manager) hasValidCertificate(host string) bool {
	now := m.cfg.Now()
	for _, c := range m.active.Load().cache.AllMatchingCertificates(host) {
		if c.Leaf != nil && now.Before(c.Leaf.NotAfter) {
			return true
		}
	}
	return false
}

// OnEvent records certmagic's issuance results in gw:certs and drives the throttle.
func (m *Manager) OnEvent(ctx context.Context, event string, data map[string]any) error {
	if event != "cert_obtained" && event != "cert_failed" {
		return nil
	}
	host := routes.NormalizeHost(fmt.Sprint(data["identifier"]))
	renewal, _ := data["renewal"].(bool)
	status := m.readStatus(ctx, host)
	status.LastAttempt = Attempt{Renewal: renewal, At: m.cfg.Now().UTC().Format(time.RFC3339)}

	switch event {
	case "cert_obtained":
		status.LastAttempt.OK = true
		if path, _ := data["certificate_path"].(string); path != "" {
			if cert, err := m.describe(ctx, path); err == nil {
				status.Current = cert
			} else {
				m.cfg.Log.Warn("cannot read obtained certificate", "host", host, "err", err)
			}
		}
		m.mu.Lock()
		delete(m.throttled, host)
		m.mu.Unlock()
		m.cfg.Log.Info("certificate obtained", "host", host, "renewal", renewal)
	case "cert_failed":
		msg := "unknown error"
		if err, ok := data["error"].(error); ok && err != nil {
			msg = err.Error()
		}
		status.LastAttempt.Error = scrubSecrets(msg)
		m.throttle(host)
		m.cfg.Log.Warn("certificate failed", "host", host, "renewal", renewal, "err", status.LastAttempt.Error)
	}

	raw, err := json.Marshal(status)
	if err != nil {
		return err
	}
	if err := m.cfg.Redis.HSet(ctx, KeyCerts, host, raw).Err(); err != nil {
		m.cfg.Log.Warn("cannot write certificate status", "host", host, "err", err)
	}
	return nil // never veto certmagic's work because of bookkeeping
}

// TLSConfig is for the HTTPS listener; it also answers TLS-ALPN-01 challenges.
func (m *Manager) TLSConfig() *tls.Config {
	return &tls.Config{
		MinVersion: tls.VersionTLS12,
		NextProtos: []string{"h2", "http/1.1", "acme-tls/1"},
		GetCertificate: func(hello *tls.ClientHelloInfo) (*tls.Certificate, error) {
			return m.active.Load().config.GetCertificate(hello)
		},
	}
}

// HTTPHandler answers ACME HTTP-01 challenges and passes everything else to next.
func (m *Manager) HTTPHandler(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if certmagic.LooksLikeHTTPChallenge(r) && m.active.Load().issuer.HandleHTTPChallenge(w, r) {
			return
		}
		next.ServeHTTP(w, r)
	})
}

// Reset drops every certificate and the ACME account (memory and Redis) and clears
// the throttle. Used after the local test CA restarts with a new root.
func (m *Manager) Reset(ctx context.Context) error {
	old := m.active.Swap(m.newInstance())
	old.cache.Stop()
	m.mu.Lock()
	m.throttled = map[string]throttle{}
	m.mu.Unlock()
	if err := m.cfg.Store.DeleteAll(ctx); err != nil {
		return err
	}
	m.cfg.Log.Info("tls reset: certificates and account cleared")
	return nil
}

// Close stops certmagic's background maintenance.
func (m *Manager) Close() { m.active.Load().cache.Stop() }

func (m *Manager) throttle(host string) {
	m.mu.Lock()
	defer m.mu.Unlock()
	t := m.throttled[host]
	if route, ok := m.cfg.Table.Lookup(host); ok {
		t.routeV = route.V
	}
	t.failures++
	wait := throttleBase
	for i := 1; i < t.failures && wait < throttleMax; i++ {
		wait *= 2
	}
	if wait > throttleMax {
		wait = throttleMax
	}
	t.until = m.cfg.Now().Add(wait)
	m.throttled[host] = t
}

func (m *Manager) readStatus(ctx context.Context, host string) Status {
	var st Status
	if raw, err := m.cfg.Redis.HGet(ctx, KeyCerts, host).Bytes(); err == nil {
		_ = json.Unmarshal(raw, &st)
	}
	return st
}

func (m *Manager) describe(ctx context.Context, path string) (*Certificate, error) {
	chain, err := m.cfg.Store.Load(ctx, path)
	if err != nil {
		return nil, err
	}
	block, _ := pem.Decode(chain)
	if block == nil {
		return nil, errors.New("no PEM block")
	}
	leaf, err := x509.ParseCertificate(block.Bytes)
	if err != nil {
		return nil, err
	}
	return &Certificate{
		Issuer:   leaf.Issuer.CommonName,
		NotAfter: leaf.NotAfter.UTC().Format(time.RFC3339),
		Serial:   leaf.SerialNumber.Text(16),
	}, nil
}

var (
	pemBlock = regexp.MustCompile(`(?s)-----BEGIN [A-Z ]+-----.*?-----END [A-Z ]+-----`)
	jwsLike  = regexp.MustCompile(`[A-Za-z0-9_-]{100,}(\.[A-Za-z0-9_-]+)*`)
)

// scrubSecrets keeps a CA's error readable but drops anything that looks like key
// material or a signed ACME payload.
func scrubSecrets(s string) string {
	s = pemBlock.ReplaceAllString(s, "[pem redacted]")
	s = jwsLike.ReplaceAllString(s, "[redacted]")
	if len(s) > 500 {
		s = s[:500] + "…"
	}
	return s
}
