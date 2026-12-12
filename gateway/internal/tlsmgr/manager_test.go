package tlsmgr

import (
	"bytes"
	"context"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"errors"
	"log/slog"
	"math/big"
	"strings"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/routes"
	"trackr/gateway/internal/tlsstore"
)

type fakeTable struct {
	loaded bool
	m      map[string]routes.Route
}

func (f *fakeTable) Loaded() bool { return f.loaded }
func (f *fakeTable) Lookup(h string) (routes.Route, bool) {
	r, ok := f.m[routes.NormalizeHost(h)]
	return r, ok
}

type clock struct{ t time.Time }

func (c *clock) now() time.Time { return c.t }

type fixture struct {
	m     *Manager
	mr    *miniredis.Miniredis
	store *tlsstore.Store
	table *fakeTable
	clock *clock
}

func newFixture(t *testing.T) *fixture {
	t.Helper()
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	store, err := tlsstore.New(rdb, bytes.Repeat([]byte{7}, 32), "gw:tls:")
	if err != nil {
		t.Fatal(err)
	}
	table := &fakeTable{loaded: true, m: map[string]routes.Route{
		"track.shop.localhost":  {Container: "c", TLS: "allow", DomainState: "active"},
		"denied.shop.localhost": {Container: "c", TLS: "deny"},
	}}
	c := &clock{t: time.Date(2026, 12, 12, 10, 0, 0, 0, time.UTC)}
	m, err := New(Config{
		Directory: "https://localhost:14000/dir",
		Email:     "ops@trackr.localhost",
		Store:     store,
		Redis:     rdb,
		Table:     table,
		Log:       slog.New(slog.NewJSONHandler(&bytes.Buffer{}, nil)),
		Now:       c.now,
	})
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(m.Close)
	return &fixture{m: m, mr: mr, store: store, table: table, clock: c}
}

func TestDecisionAllowsOnlyTLSAllowedHosts(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	if err := f.m.Decide(ctx, "track.shop.localhost"); err != nil {
		t.Fatalf("allowed host refused: %v", err)
	}
	for _, name := range []string{"denied.shop.localhost", "unknown.shop.localhost"} {
		if err := f.m.Decide(ctx, name); err == nil {
			t.Fatalf("%s was allowed", name)
		}
	}
	f.table.loaded = false
	if err := f.m.Decide(ctx, "track.shop.localhost"); err == nil {
		t.Fatal("allowed before the route map loaded")
	}
}

func TestDecisionNormalisesAndRefusesIPs(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	if err := f.m.Decide(ctx, "TRACK.Shop.localhost."); err != nil {
		t.Fatalf("normalised name refused: %v", err)
	}
	f.table.m["127.0.0.1"] = routes.Route{TLS: "allow"}
	f.table.m["::1"] = routes.Route{TLS: "allow"}
	for _, ip := range []string{"127.0.0.1", "::1"} {
		if err := f.m.Decide(ctx, ip); err == nil {
			t.Fatalf("IP %s was allowed", ip)
		}
	}
}

func TestFailedEventThrottlesWithBackoff(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	const h = "track.shop.localhost"
	fail := func() {
		_ = f.m.OnEvent(ctx, "cert_failed", map[string]any{"identifier": h, "renewal": false, "error": errors.New("urn:ietf:params:acme:error:connection")})
	}
	advance := func(d time.Duration) { f.clock.t = f.clock.t.Add(d) }

	fail()
	if f.m.Decide(ctx, h) == nil {
		t.Fatal("allowed right after a failure")
	}
	advance(119 * time.Second)
	if f.m.Decide(ctx, h) == nil {
		t.Fatal("allowed before 2 minutes")
	}
	advance(2 * time.Second)
	if err := f.m.Decide(ctx, h); err != nil {
		t.Fatalf("refused after 2 minutes: %v", err)
	}

	fail()
	advance(3*time.Minute + 59*time.Second)
	if f.m.Decide(ctx, h) == nil {
		t.Fatal("second failure must throttle for 4 minutes")
	}
	advance(2 * time.Second)
	if f.m.Decide(ctx, h) != nil {
		t.Fatal("refused after 4 minutes")
	}

	for i := 0; i < 10; i++ {
		fail()
	}
	advance(time.Hour + time.Second)
	if f.m.Decide(ctx, h) != nil {
		t.Fatal("throttle must be capped at 1 hour")
	}
}

func TestObtainedEventWritesCurrentAndClearsThrottle(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	const h = "track.shop.localhost"
	_ = f.m.OnEvent(ctx, "cert_failed", map[string]any{"identifier": h, "renewal": false, "error": errors.New("boom")})

	notAfter := storeTestCert(t, f, "certificates/pebble/track.shop.localhost/track.shop.localhost.crt", h)
	if err := f.m.OnEvent(ctx, "cert_obtained", map[string]any{
		"identifier": h, "renewal": false, "issuer": "pebble",
		"certificate_path": "certificates/pebble/track.shop.localhost/track.shop.localhost.crt",
	}); err != nil {
		t.Fatal(err)
	}

	st := readStatus(t, f, h)
	if st.Current == nil || st.Current.NotAfter != notAfter.UTC().Format(time.RFC3339) || st.Current.Issuer != "Test Intermediate" || st.Current.Serial == "" {
		t.Fatalf("current = %+v", st.Current)
	}
	if !st.LastAttempt.OK || st.LastAttempt.Renewal {
		t.Fatalf("last_attempt = %+v", st.LastAttempt)
	}
	if err := f.m.Decide(ctx, h); err != nil {
		t.Fatalf("throttle not cleared: %v", err)
	}
}

func TestRenewalFailureKeepsCurrent(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	const h = "track.shop.localhost"
	storeTestCert(t, f, "c/h.crt", h)
	_ = f.m.OnEvent(ctx, "cert_obtained", map[string]any{"identifier": h, "renewal": false, "certificate_path": "c/h.crt"})
	before := readStatus(t, f, h).Current

	pemErr := errors.New("order failed: -----BEGIN CERTIFICATE-----\nMIIBsecret\n-----END CERTIFICATE----- urn:ietf:params:acme:error:rateLimited")
	_ = f.m.OnEvent(ctx, "cert_failed", map[string]any{"identifier": h, "renewal": true, "error": pemErr})

	st := readStatus(t, f, h)
	if st.Current == nil || *st.Current != *before {
		t.Fatalf("current changed: %+v -> %+v", before, st.Current)
	}
	if st.LastAttempt.OK || !st.LastAttempt.Renewal || !strings.Contains(st.LastAttempt.Error, "rateLimited") {
		t.Fatalf("last_attempt = %+v", st.LastAttempt)
	}
	if strings.Contains(st.LastAttempt.Error, "MIIB") || strings.Contains(st.LastAttempt.Error, "BEGIN") {
		t.Fatalf("PEM leaked into the error: %q", st.LastAttempt.Error)
	}
}

func TestResetClearsStoreAndThrottle(t *testing.T) {
	f := newFixture(t)
	ctx := context.Background()
	const h = "track.shop.localhost"
	storeTestCert(t, f, "c/h.crt", h)
	_ = f.m.OnEvent(ctx, "cert_failed", map[string]any{"identifier": h, "error": errors.New("x")})

	if err := f.m.Reset(ctx); err != nil {
		t.Fatal(err)
	}
	if f.store.Exists(ctx, "c/h.crt") {
		t.Fatal("store not cleared")
	}
	if err := f.m.Decide(ctx, h); err != nil {
		t.Fatalf("throttle not cleared: %v", err)
	}
}

// storeTestCert saves a certificate issued by a throwaway "Test Intermediate" CA.
func storeTestCert(t *testing.T, f *fixture, path, host string) time.Time {
	t.Helper()
	caKey, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	ca := &x509.Certificate{SerialNumber: big.NewInt(1), Subject: pkix.Name{CommonName: "Test Intermediate"}, NotBefore: time.Now().Add(-time.Hour), NotAfter: time.Now().Add(48 * time.Hour), IsCA: true, BasicConstraintsValid: true, KeyUsage: x509.KeyUsageCertSign}
	caDER, _ := x509.CreateCertificate(rand.Reader, ca, ca, &caKey.PublicKey, caKey)
	caCert, _ := x509.ParseCertificate(caDER)

	leafKey, _ := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	notAfter := time.Now().Add(time.Hour).Truncate(time.Second)
	leaf := &x509.Certificate{SerialNumber: big.NewInt(4242), Subject: pkix.Name{CommonName: host}, DNSNames: []string{host}, NotBefore: time.Now().Add(-time.Minute), NotAfter: notAfter}
	leafDER, _ := x509.CreateCertificate(rand.Reader, leaf, caCert, &leafKey.PublicKey, caKey)

	chain := append(pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: leafDER}), pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: caDER})...)
	if err := f.store.Store(context.Background(), path, chain); err != nil {
		t.Fatal(err)
	}
	return notAfter
}

func readStatus(t *testing.T, f *fixture, host string) Status {
	t.Helper()
	raw := f.mr.HGet(KeyCerts, host)
	var st Status
	if err := json.Unmarshal([]byte(raw), &st); err != nil {
		t.Fatalf("gw:certs[%s] = %q: %v", host, raw, err)
	}
	return st
}
