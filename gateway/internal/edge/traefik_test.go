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

// Traefik ranks routers by rule length unless told otherwise. Another stack on the same
// Traefik with a longer wildcard rule for the customer's parent domain would take the
// connection, and the gateway would never see the handshake that issues the certificate.
func TestTraefikCustomDomainOutranksLongerWildcardRules(t *testing.T) {
	const host = "data.shop.example"
	otherStack := "HostSNI(`shop.example`) || HostSNIRegexp(`^[a-z0-9-]+\\.shop\\.example$`)"

	routers := TraefikConfig([]string{host}, opt)["tcp"].(map[string]any)["routers"].(map[string]any)
	priority, _ := routers[routerName(host)].(map[string]any)["priority"].(int)
	if priority <= len(otherStack) {
		t.Fatalf("priority = %d: a wildcard rule of length %d on the same Traefik would win", priority, len(otherStack))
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

const (
	staticRule      = "HostSNIRegexp(`^[a-z0-9-]+\\.[a-z0-9-]+\\.trk\\.trackr\\.bd$`)"
	serviceJSON     = `{"trackr-gateway-tls":{"loadBalancer":{"servers":[{"address":"127.0.0.1:18743"}]}}}`
	proxyServiceTCP = `"serversTransports":{"trackr-proxy":{"proxyProtocol":{"version":2}}},` +
		`"services":{"trackr-gateway-tls":{"loadBalancer":{"servers":[{"address":"127.0.0.1:18743"}],"serversTransport":"trackr-proxy"}}}`
	staticRouter = `"trackr-static":{"entryPoints":["websecure"],"rule":"HostSNIRegexp(` + "`" +
		`^[a-z0-9-]+\\.[a-z0-9-]+\\.trk\\.trackr\\.bd$` + "`" + `)","service":"trackr-gateway-tls","tls":{"passthrough":true}}`
)

func configJSON(t *testing.T, hosts []string, change func(*TraefikOptions)) string {
	t.Helper()
	o := opt
	change(&o)
	raw, err := json.Marshal(TraefikConfig(hosts, o))
	if err != nil {
		t.Fatal(err)
	}
	return string(raw)
}

func TestTraefikConfigForEachOption(t *testing.T) {
	proxied := func(o *TraefikOptions) { o.ProxyProtocol = true }
	static := func(o *TraefikOptions) { o.StaticRule = staticRule }
	for name, tc := range map[string]struct {
		change func(*TraefikOptions)
		want   string
	}{
		"neither":        {func(*TraefikOptions) {}, `{"tcp":{"services":` + serviceJSON + `}}`},
		"PROXY protocol": {proxied, `{"tcp":{` + proxyServiceTCP + `}}`},
		"static rule":    {static, `{"tcp":{"routers":{` + staticRouter + `},"services":` + serviceJSON + `}}`},
		"both":           {func(o *TraefikOptions) { proxied(o); static(o) }, `{"tcp":{"routers":{` + staticRouter + `},` + proxyServiceTCP + `}}`},
	} {
		if got := configJSON(t, nil, tc.change); got != tc.want {
			t.Errorf("%s:\n got %s\nwant %s", name, got, tc.want)
		}
	}
}

func TestTraefikStaticRouterStandsBesideCustomDomains(t *testing.T) {
	got := configJSON(t, []string{"track.shop.example", "abc.eu.trk.trackr.bd"}, func(o *TraefikOptions) { o.StaticRule = staticRule })
	if !strings.Contains(got, staticRouter) || !strings.Contains(got, "HostSNI(`track.shop.example`)") || strings.Contains(got, "abc.eu") {
		t.Fatalf("got %s", got)
	}
}

func TestCheckStaticRule(t *testing.T) {
	for _, ok := range []string{"", staticRule, "HostSNI(`a.example`)"} {
		if err := CheckStaticRule(ok); err != nil {
			t.Errorf("%q: %v", ok, err)
		}
	}
	for _, bad := range []string{"Host(`a.example`)", " HostSNI(`a`)", "hostsni(`a`)", "HostSNI(`a`)\n", "HostSNI(`a`)\r|| HostSNI(`b`)"} {
		if err := CheckStaticRule(bad); err == nil || !strings.Contains(err.Error(), "GW_TRAEFIK_STATIC_RULE") {
			t.Errorf("%q: error = %v, want one naming the variable", bad, err)
		}
	}
}
