package edge

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

type fakeHosts struct {
	loaded bool
	hosts  []string
}

func (f fakeHosts) Loaded() bool       { return f.loaded }
func (f fakeHosts) TLSHosts() []string { return f.hosts }

var opt = TraefikOptions{EntryPoint: "websecure", Address: "127.0.0.1:18743", Skip: []string{".trk.trackr.bd"}}

func TestTraefikConfigRoutesApprovedCustomDomains(t *testing.T) {
	cfg := TraefikConfig([]string{"track.shop.example", "abc.eu.trk.trackr.bd", "bad`host", "x.example) || HostSNI(`*"}, opt)
	raw, _ := json.Marshal(cfg)
	body := string(raw)

	if !strings.Contains(body, "HostSNI(`track.shop.example`)") {
		t.Fatalf("custom domain missing: %s", body)
	}
	if strings.Contains(body, "abc.eu.trk.trackr.bd") {
		t.Fatalf("host under a skipped suffix must not get its own router: %s", body)
	}
	if strings.Contains(body, "bad") || strings.Contains(body, "HostSNI(`*") {
		t.Fatalf("invalid host leaked into a rule: %s", body)
	}
	if !strings.Contains(body, `"passthrough":true`) || !strings.Contains(body, `"address":"127.0.0.1:18743"`) {
		t.Fatalf("router must pass TLS through to the gateway: %s", body)
	}
	routers := cfg["tcp"].(map[string]any)["routers"].(map[string]any)
	if len(routers) != 1 {
		t.Fatalf("want 1 router, got %d", len(routers))
	}
}

func TestTraefikConfigStableRouterNames(t *testing.T) {
	a := TraefikConfig([]string{"a.example", "b.example"}, opt)["tcp"].(map[string]any)["routers"].(map[string]any)
	b := TraefikConfig([]string{"b.example", "a.example"}, opt)["tcp"].(map[string]any)["routers"].(map[string]any)
	for name := range a {
		if _, ok := b[name]; !ok {
			t.Fatalf("router name %s changed with order", name)
		}
	}
}

func TestTraefikHandler(t *testing.T) {
	rec := httptest.NewRecorder()
	TraefikHandler(fakeHosts{}, opt).ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/traefik", nil))
	if rec.Code != http.StatusServiceUnavailable {
		t.Fatalf("before routes load: got %d, want 503", rec.Code)
	}

	rec = httptest.NewRecorder()
	TraefikHandler(fakeHosts{loaded: true}, opt).ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "/traefik", nil))
	// Traefik refuses an empty routers object, so it must be left out.
	if rec.Code != http.StatusOK || strings.Contains(rec.Body.String(), `"routers"`) || !strings.Contains(rec.Body.String(), serviceName) {
		t.Fatalf("empty table: got %d %s", rec.Code, rec.Body.String())
	}
}
