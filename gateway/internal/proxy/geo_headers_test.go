package proxy

import (
	"bufio"
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/http/httptest"
	"net/netip"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/maxmind/mmdbwriter"
	"github.com/maxmind/mmdbwriter/mmdbtype"
	"github.com/pires/go-proxyproto"
	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/events"
	"trackr/gateway/internal/geo"
	"trackr/gateway/internal/ingress"
	"trackr/gateway/internal/logx"
	"trackr/gateway/internal/reqlog"
	"trackr/gateway/internal/routes"
	"trackr/gateway/internal/usage"
)

const (
	usVisitor       = "198.51.100.7"
	caVisitor       = "203.0.113.9"
	ipv6Visitor     = "2001:4860::8888"
	accentVisitor   = "198.51.101.7"
	newlineVisitor  = "198.51.102.7"
	nonLatinVisitor = "198.51.103.7"
	unknownVisitor  = "192.0.2.55"  // not in the database
	oddVisitor      = "192.88.99.1" // in the database with a value that is not a country code
)

// The three headers the gateway sets, and what callers in these tests try to send.
var (
	ourHeaders = []string{"X-GEO-Country", "X-GEO-Country-Name", "X-GEO-Ipaddress"}
	forged     = map[string]string{
		"X-GEO-Country": "FR", "X-GEO-Country-Name": "France", "X-GEO-Ipaddress": "1.1.1.1",
		"X-GEO-City": "Paris", "X-Geo-Region": "IDF", "x-geo-postalcode": "75001",
	}
)

// countryDB is a real MMDB file with the record structure country databases use. It also
// answers for addresses that are not public, so only the address check can say no to them.
func countryDB(t *testing.T) *geo.DB {
	t.Helper()
	tree, err := mmdbwriter.New(mmdbwriter.Options{DatabaseType: "GeoLite2-Country", IncludeReservedNetworks: true})
	if err != nil {
		t.Fatal(err)
	}
	for cidr, c := range map[string][2]string{
		"198.51.100.0/24": {"US", "United States"},
		"203.0.113.0/24":  {"CA", "Canada"},
		"2001:4860::/32":  {"CA", "Canada"},
		"198.51.101.0/24": {"CI", "Côte d'Ivoire"},
		"198.51.102.0/24": {"US", "United\r\nX-Injected: 1"},
		"198.51.103.0/24": {"BD", "বাংলাদেশ"},
		"192.88.99.0/24":  {"USA", "United States"},
		"10.0.0.0/8":      {"US", "United States"},
		"127.0.0.0/8":     {"US", "United States"},
		"169.254.0.0/16":  {"US", "United States"},
		"fc00::/7":        {"US", "United States"},
		"fe80::/10":       {"US", "United States"},
	} {
		_, network, err := net.ParseCIDR(cidr)
		if err != nil {
			t.Fatal(err)
		}
		if err := tree.Insert(network, mmdbtype.Map{"country": mmdbtype.Map{
			"iso_code": mmdbtype.String(c[0]),
			"names":    mmdbtype.Map{"en": mmdbtype.String(c[1])},
		}}); err != nil {
			t.Fatal(err)
		}
	}
	var buf bytes.Buffer
	if _, err := tree.WriteTo(&buf); err != nil {
		t.Fatal(err)
	}
	path := filepath.Join(t.TempDir(), "country.mmdb")
	if err := os.WriteFile(path, buf.Bytes(), 0o644); err != nil {
		t.Fatal(err)
	}
	return geo.Open(path, logx.New(io.Discard))
}

// geoRequest sends one request through the handler and returns the headers the container
// received. sent are the caller's own headers, stored with exactly the case given.
func geoRequest(t *testing.T, r routes.Route, locations Locations, remoteAddr string, sent map[string]string) http.Header {
	t.Helper()
	var got http.Header
	up := httptest.NewServer(http.HandlerFunc(func(_ http.ResponseWriter, r *http.Request) { got = r.Header.Clone() }))
	defer up.Close()
	r.Container, r.State, r.Upstream = "qqmc59sw", "running", up.Listener.Addr().String()
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{host: r}}
	h := NewWithOptions(tb, logx.New(io.Discard), Options{Locations: locations})

	req := httptest.NewRequest(http.MethodGet, "/g/collect?en=page_view", nil)
	req.Host = host
	req.RemoteAddr = remoteAddr
	for k, v := range sent {
		req.Header[k] = []string{v}
	}
	rec := httptest.NewRecorder()
	h.ServeHTTP(rec, req)
	if rec.Code != http.StatusOK || got == nil {
		t.Fatalf("not forwarded: %d %s", rec.Code, rec.Body)
	}
	return got
}

// wantGeo checks every X-GEO-* header the container received: these and no others.
func wantGeo(t *testing.T, got http.Header, country, name, ip string) {
	t.Helper()
	want := map[string]string{}
	for i, v := range []string{country, name, ip} {
		if v != "" {
			want[http.CanonicalHeaderKey(ourHeaders[i])] = v
		}
	}
	for k, v := range got {
		if !strings.HasPrefix(strings.ToUpper(k), "X-GEO-") {
			continue
		}
		if len(v) != 1 || v[0] != want[k] {
			t.Errorf("%s = %q, want %q", k, v, want[k])
		}
	}
	for k, v := range want {
		if len(got[k]) == 0 {
			t.Errorf("%s is missing, want %q", k, v)
		}
	}
}

var geoOn = routes.Route{GeoHeaders: true}

func TestGeoHeadersForUSVisitor(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), usVisitor+":5555", nil), "US", "United States", usVisitor)
}

func TestGeoHeadersForCanadianVisitor(t *testing.T) {
	r := routes.Route{GeoHeaders: true, Role: "tagging"}
	wantGeo(t, geoRequest(t, r, countryDB(t), caVisitor+":5555", nil), "CA", "Canada", caVisitor)
}

func TestNoGeoHeadersWithTheSettingOff(t *testing.T) {
	wantGeo(t, geoRequest(t, routes.Route{}, countryDB(t), usVisitor+":5555", nil), "", "", "")
}

func TestCallerGeoHeadersAreReplacedWithTheSettingOn(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), usVisitor+":5555", forged), "US", "United States", usVisitor)
}

func TestCallerGeoHeadersAreRemovedWithTheSettingOff(t *testing.T) {
	wantGeo(t, geoRequest(t, routes.Route{}, countryDB(t), usVisitor+":5555", forged), "", "", "")
}

func TestFailedLookupSendsOnlyTheAddress(t *testing.T) {
	db := countryDB(t)
	missing := geo.Open(filepath.Join(t.TempDir(), "none.mmdb"), logx.New(io.Discard))
	for name, tc := range map[string]struct {
		locations Locations
		visitor   string
	}{
		"no database configured": {nil, usVisitor},
		"database file missing":  {missing, usVisitor},
		"address not listed":     {db, unknownVisitor},
		"not a country code":     {db, oddVisitor},
	} {
		t.Run(name, func(t *testing.T) {
			wantGeo(t, geoRequest(t, geoOn, tc.locations, tc.visitor+":5555", forged), "", "", tc.visitor)
		})
	}
}

func TestNoGeoHeadersWithoutAPublicAddress(t *testing.T) {
	db := countryDB(t)
	for name, remote := range map[string]string{
		"private":               "10.1.2.3:5555",
		"private, mapped":       "[::ffff:10.1.2.3]:5555",
		"private IPv6":          "[fd00::1]:5555",
		"loopback":              "127.0.0.1:5555",
		"loopback IPv6":         "[::1]:5555",
		"link-local":            "169.254.1.1:5555",
		"link-local IPv6":       "[fe80::1%eth0]:5555",
		"unspecified":           "0.0.0.0:5555",
		"unspecified IPv6":      "[::]:5555",
		"not an address at all": "@",
	} {
		t.Run(name, func(t *testing.T) {
			wantGeo(t, geoRequest(t, geoOn, db, remote, forged), "", "", "")
		})
	}
}

func TestIPv4MappedVisitorIsSentAsIPv4(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), "[::ffff:"+usVisitor+"]:5555", nil), "US", "United States", usVisitor)
}

func TestIPv6VisitorIsSentAsIPv6(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), "["+ipv6Visitor+"]:5555", nil), "CA", "Canada", ipv6Visitor)
}

func TestIPv6ZoneIsNotSent(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), "[2001:4860:4860::8888%eth0]:5555", nil), "CA", "Canada", "2001:4860:4860::8888")
}

// Headers named in Connection are dropped on the way; ours must be set after that.
func TestConnectionHeaderCannotRemoveGeoHeaders(t *testing.T) {
	sent := map[string]string{"Connection": "X-Geo-Ipaddress, X-Geo-Country, X-Geo-Country-Name"}
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), usVisitor+":5555", sent), "US", "United States", usVisitor)
}

// trailersReceived sends a chunked POST over a real connection, with one GEO trailer and one
// other, and returns the trailers the container saw: announced names with their values.
func trailersReceived(t *testing.T, r routes.Route) http.Header {
	t.Helper()
	got := make(chan http.Header, 1)
	up := httptest.NewServer(http.HandlerFunc(func(_ http.ResponseWriter, r *http.Request) {
		_, _ = io.Copy(io.Discard, r.Body) // trailer values are known only after the body
		got <- r.Trailer.Clone()
	}))
	defer up.Close()
	r.Container, r.State, r.Upstream = "qqmc59sw", "running", up.Listener.Addr().String()
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{host: r}}
	gw := httptest.NewServer(NewWithOptions(tb, logx.New(io.Discard), Options{Locations: countryDB(t)}))
	defer gw.Close()

	c, err := net.Dial("tcp", gw.Listener.Addr().String())
	if err != nil {
		t.Fatal(err)
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(5 * time.Second))
	_, _ = fmt.Fprintf(c, "POST /g/collect HTTP/1.1\r\nHost: %s\r\nConnection: close\r\nTransfer-Encoding: chunked\r\n"+
		"Trailer: X-GEO-Country, X-Checksum\r\n\r\n5\r\nhello\r\n0\r\nX-GEO-Country: FR\r\nX-Checksum: abc\r\n\r\n", host)
	res, err := http.ReadResponse(bufio.NewReader(c), nil)
	if err != nil {
		t.Fatal(err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("not forwarded: %d", res.StatusCode)
	}
	return <-got
}

func TestCallerGeoTrailersAreRemoved(t *testing.T) {
	for name, r := range map[string]routes.Route{"setting on": geoOn, "setting off": {}} {
		t.Run(name, func(t *testing.T) {
			got := trailersReceived(t, r)
			if v, ok := got["X-Geo-Country"]; ok {
				t.Errorf("the container saw the trailer X-GEO-Country (%q)", v)
			}
			if _, ok := got["X-Checksum"]; !ok {
				t.Errorf("another trailer was removed too: %v", got)
			}
		})
	}
}

func TestPreviewRouteTrailersAreUntouched(t *testing.T) {
	if got := trailersReceived(t, routes.Route{Role: "preview"}); len(got) != 2 {
		t.Errorf("trailers = %v, want both", got)
	}
}

func TestCountryNameIsSentWithoutAccents(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), accentVisitor+":5555", nil), "CI", "Cote d'Ivoire", accentVisitor)
}

func TestCountryNameWithALineBreakIsNotSent(t *testing.T) {
	got := geoRequest(t, geoOn, countryDB(t), newlineVisitor+":5555", nil)
	wantGeo(t, got, "US", "", newlineVisitor)
	if got.Get("X-Injected") != "" {
		t.Error("the database injected a header")
	}
}

func TestCountryNameInAnotherScriptIsNotSent(t *testing.T) {
	wantGeo(t, geoRequest(t, geoOn, countryDB(t), nonLatinVisitor+":5555", nil), "BD", "", nonLatinVisitor)
}

func TestPreviewRouteGeoHeadersAreUntouched(t *testing.T) {
	r := routes.Route{GeoHeaders: true, Role: "preview"}
	wantGeo(t, geoRequest(t, r, countryDB(t), usVisitor+":5555", nil), "", "", "")

	got := geoRequest(t, r, countryDB(t), usVisitor+":5555", forged)
	for k, v := range forged {
		if got.Get(k) != v {
			t.Errorf("%s = %q, want %q as the tagging server relayed it", k, got.Get(k), v)
		}
	}
}

// Everything the gateway keeps about a request that carried X-GEO-Ipaddress: its log lines
// (also when the container cannot be reached) and what the counters and request log write.
func TestAddressSentInAHeaderIsNotKept(t *testing.T) {
	var sent string
	up := httptest.NewServer(http.HandlerFunc(func(_ http.ResponseWriter, r *http.Request) { sent = r.Header.Get("X-GEO-Ipaddress") }))
	defer up.Close()
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	defer rdb.Close()
	meter, names, entries := usage.New(rdb, time.Now), events.New(rdb, time.Now), reqlog.New(rdb)
	logs := &bytes.Buffer{}
	const deadHost = "dead.eu.trk.localhost"
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host:     {Container: "qqmc59sw", State: "running", Upstream: up.Listener.Addr().String(), GeoHeaders: true},
		deadHost: {Container: "dead", State: "running", Upstream: "127.0.0.1:1", GeoHeaders: true},
	}}
	h := NewWithOptions(tb, logx.New(logs), Options{Counter: meter, Events: names, Recorder: entries, Locations: countryDB(t)})

	var answers strings.Builder
	for _, hst := range []string{host, deadHost} {
		req := httptest.NewRequest(http.MethodGet, "/g/collect?en=page_view", nil)
		req.Host, req.RemoteAddr = hst, usVisitor+":5555"
		rec := httptest.NewRecorder()
		h.ServeHTTP(rec, req)
		answers.WriteString(rec.Body.String())
	}
	for _, flush := range []func(context.Context) error{meter.Flush, names.Flush, entries.Flush} {
		if err := flush(context.Background()); err != nil {
			t.Fatal(err)
		}
	}

	if sent != usVisitor {
		t.Fatalf("X-GEO-Ipaddress = %q, want %s", sent, usVisitor)
	}
	stored := mr.Dump()
	if !strings.Contains(logs.String(), "upstream error") || !strings.Contains(stored, "/g/collect") {
		t.Fatalf("nothing kept to check: %s %s", logs, stored)
	}
	for what, text := range map[string]string{"log": logs.String(), "Redis": stored, "answer": answers.String()} {
		if strings.Contains(text, usVisitor) {
			t.Errorf("%s holds the visitor's address: %s", what, text)
		}
	}
}

// The whole path: PROXY header from the edge, listener, handler, container.
func TestVisitorAddressArrivesThroughTheProxyProtocol(t *testing.T) {
	up := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_ = json.NewEncoder(w).Encode([]string{r.Header.Get("X-Forwarded-For"), r.Header.Get("X-GEO-Country"), r.Header.Get("X-GEO-Ipaddress")})
	}))
	defer up.Close()
	logs := &bytes.Buffer{} // slog serialises writes; read only after the server has stopped
	log := logx.New(logs)
	rec := &fakeRecorder{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host: {Container: "qqmc59sw", State: "running", Upstream: up.Listener.Addr().String(), GeoHeaders: true},
	}}
	trusted, err := ingress.ParseTrusted("127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	ln, err := ingress.Listen("127.0.0.1:0", trusted, log)
	if err != nil {
		t.Fatal(err)
	}
	served := make(chan struct{}, 4)
	inner := NewWithOptions(tb, log, Options{Locations: countryDB(t), Recorder: rec})
	srv := &http.Server{ErrorLog: ingress.ErrorLog(log), Handler: http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		inner.ServeHTTP(w, r)
		served <- struct{}{}
	})}
	go func() { _ = srv.Serve(ln) }()
	defer srv.Close()

	cases := []struct {
		version byte
		source  string
		country string
	}{{1, usVisitor, "US"}, {2, caVisitor, "CA"}}
	for _, tc := range cases {
		c, err := net.Dial("tcp", ln.Addr().String())
		if err != nil {
			t.Fatal(err)
		}
		_ = c.SetDeadline(time.Now().Add(5 * time.Second))
		src := net.TCPAddrFromAddrPort(netip.AddrPortFrom(netip.MustParseAddr(tc.source), 4000))
		dst := net.TCPAddrFromAddrPort(netip.MustParseAddrPort("192.0.2.1:443"))
		if _, err := proxyproto.HeaderProxyFromAddrs(tc.version, src, dst).WriteTo(c); err != nil {
			t.Fatal(err)
		}
		_, _ = fmt.Fprintf(c, "GET /g/collect?en=page_view HTTP/1.1\r\nHost: %s\r\nConnection: close\r\n\r\n", host)
		res, err := http.ReadResponse(bufio.NewReader(c), nil)
		if err != nil {
			t.Fatalf("v%d: %v", tc.version, err)
		}
		var got []string
		if err := json.NewDecoder(res.Body).Decode(&got); err != nil {
			t.Fatal(err)
		}
		_ = c.Close()
		if got[0] != tc.source || got[1] != tc.country || got[2] != tc.source {
			t.Errorf("v%d: container saw %q, want [%s %s %s]", tc.version, got, tc.source, tc.country, tc.source)
		}
		<-served
	}
	_ = srv.Close()

	entries, _ := json.Marshal([]reqlog.Entry{rec.got[0].e, rec.got[1].e})
	if !strings.Contains(logs.String(), `"msg":"request"`) {
		t.Fatalf("no request lines: %s", logs)
	}
	for _, addr := range []string{usVisitor, caVisitor} {
		if strings.Contains(logs.String()+string(entries), addr) {
			t.Errorf("visitor address %s kept: %s %s", addr, logs, entries)
		}
	}
}
