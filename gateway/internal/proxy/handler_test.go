package proxy

import (
	"bytes"
	"crypto/tls"
	"encoding/json"
	"io"
	"net"
	"net/http"
	"net/http/httptest"
	"regexp"
	"slices"
	"strings"
	"testing"

	"trackr/gateway/internal/logx"
	"trackr/gateway/internal/reqlog"
	"trackr/gateway/internal/routes"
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

const host = "qqmc59sw.eu.trk.localhost"

// upstream echoes the request headers it received as JSON.
func newUpstream(t *testing.T) *httptest.Server {
	t.Helper()
	up := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(map[string]string{
			"host":  r.Host,
			"xff":   r.Header.Get("X-Forwarded-For"),
			"xfh":   r.Header.Get("X-Forwarded-Host"),
			"xfp":   r.Header.Get("X-Forwarded-Proto"),
			"reqid": r.Header.Get("X-Gw-Request-Id"),
			"path":  r.URL.RequestURI(),
		})
	}))
	t.Cleanup(up.Close)
	return up
}

func setup(t *testing.T, r routes.Route) (http.Handler, *bytes.Buffer) {
	t.Helper()
	buf := &bytes.Buffer{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{host: r}}
	return New(tb, logx.New(buf)), buf
}

func do(h http.Handler, method, target, hostHeader string) *httptest.ResponseRecorder {
	req := httptest.NewRequest(method, target, nil)
	req.Host = hostHeader
	req.RemoteAddr = "203.0.113.9:5555"
	rec := httptest.NewRecorder()
	h.ServeHTTP(rec, req)
	return rec
}

func TestGatewayHealth(t *testing.T) {
	tb := &fakeTable{}
	h := New(tb, logx.New(io.Discard))

	if rec := do(h, "GET", "/_gw/health", "anything"); rec.Code != 503 {
		t.Errorf("before load: %d, want 503", rec.Code)
	}
	tb.loaded = true
	rec := do(h, "GET", "/_gw/health", "anything")
	if rec.Code != 200 || strings.TrimSpace(rec.Body.String()) != "ok" {
		t.Errorf("after load: %d %q", rec.Code, rec.Body.String())
	}
}

func TestUnknownHostIs421(t *testing.T) {
	h, _ := setup(t, routes.Route{Container: "qqmc59sw", State: "running"})
	if rec := do(h, "GET", "/g/collect", "nope.eu.trk.localhost"); rec.Code != http.StatusMisdirectedRequest {
		t.Errorf("got %d, want 421", rec.Code)
	}
}

func TestNotReadyTableIs503ForTraffic(t *testing.T) {
	h := New(&fakeTable{}, logx.New(io.Discard))
	if rec := do(h, "GET", "/g/collect", host); rec.Code != 503 {
		t.Errorf("got %d, want 503 while routes are not loaded", rec.Code)
	}
}

func TestHealthyIsOkInEveryState(t *testing.T) {
	for _, st := range []string{"awaiting_config", "provisioning", "running", "error", "paused", "disabled"} {
		h, _ := setup(t, routes.Route{Container: "qqmc59sw", State: st, LimitState: "blocked"})
		rec := do(h, "GET", "/healthy", host)
		if rec.Code != 200 || strings.TrimSpace(rec.Body.String()) != "ok" {
			t.Errorf("state %s: %d %q", st, rec.Code, rec.Body.String())
		}
	}
}

func TestBlockedAndDisabledAre403(t *testing.T) {
	up := newUpstream(t)
	for _, r := range []routes.Route{
		{Container: "c", State: "running", LimitState: "blocked", Upstream: up.Listener.Addr().String()},
		{Container: "c", State: "disabled", LimitState: "ok"},
	} {
		h, _ := setup(t, r)
		if rec := do(h, "GET", "/g/collect", host); rec.Code != 403 {
			t.Errorf("%+v: got %d, want 403", r, rec.Code)
		}
	}
}

func TestNotRunningStatesAre503WithJSON(t *testing.T) {
	for _, st := range []string{"provisioning", "error", "paused", "awaiting_config"} {
		h, _ := setup(t, routes.Route{Container: "c", State: st, LimitState: "ok"})
		rec := do(h, "GET", "/g/collect", host)
		if rec.Code != 503 || rec.Header().Get("Retry-After") != "30" {
			t.Errorf("%s: %d retry-after=%q", st, rec.Code, rec.Header().Get("Retry-After"))
		}
		var body map[string]string
		if err := json.Unmarshal(rec.Body.Bytes(), &body); err != nil || body["error"] != "container_not_running" || body["state"] != st {
			t.Errorf("%s: body %q", st, rec.Body.String())
		}
	}
}

func TestRunningIsProxiedWithForwardingHeaders(t *testing.T) {
	up := newUpstream(t)
	h, _ := setup(t, routes.Route{Container: "qqmc59sw", State: "running", LimitState: "warn", Upstream: up.Listener.Addr().String()})

	rec := do(h, "GET", "/g/collect?v=2&en=page_view", "QQMC59SW.eu.trk.localhost:8780")
	if rec.Code != 200 {
		t.Fatalf("got %d: %s", rec.Code, rec.Body.String())
	}
	var got map[string]string
	if err := json.Unmarshal(rec.Body.Bytes(), &got); err != nil {
		t.Fatal(err)
	}
	id := rec.Header().Get("X-Gw-Request-Id")
	if !regexp.MustCompile(`^[0-9a-f]{32}$`).MatchString(id) {
		t.Errorf("response request id %q", id)
	}
	if got["reqid"] != id {
		t.Errorf("upstream saw request id %q, client got %q", got["reqid"], id)
	}
	if got["host"] != "QQMC59SW.eu.trk.localhost:8780" {
		t.Errorf("upstream Host = %q; the original Host must be kept for first-party cookies", got["host"])
	}
	if got["xff"] != "203.0.113.9" || got["xfh"] != "QQMC59SW.eu.trk.localhost:8780" || got["xfp"] != "http" {
		t.Errorf("forwarding headers: %+v", got)
	}
	if got["path"] != "/g/collect?v=2&en=page_view" {
		t.Errorf("path %q", got["path"])
	}
}

func TestClientSuppliedForwardingHeadersAreReplaced(t *testing.T) {
	up := newUpstream(t)
	h, _ := setup(t, routes.Route{Container: "c", State: "running", Upstream: up.Listener.Addr().String()})
	req := httptest.NewRequest("GET", "/x", nil)
	req.Host = host
	req.RemoteAddr = "203.0.113.9:5555"
	req.Header.Set("X-Forwarded-For", "6.6.6.6")
	req.Header.Set("X-Gw-Request-Id", "spoofed")
	rec := httptest.NewRecorder()
	h.ServeHTTP(rec, req)

	var got map[string]string
	_ = json.Unmarshal(rec.Body.Bytes(), &got)
	if got["xff"] != "203.0.113.9" || got["reqid"] == "spoofed" {
		t.Errorf("client headers leaked through: %+v", got)
	}
}

func TestDeadUpstreamIs502JSON(t *testing.T) {
	l, _ := net.Listen("tcp", "127.0.0.1:0")
	dead := l.Addr().String()
	_ = l.Close()
	h, _ := setup(t, routes.Route{Container: "c", State: "running", Upstream: dead})

	rec := do(h, "GET", "/g/collect", host)
	if rec.Code != 502 || !strings.Contains(rec.Body.String(), `"upstream_unavailable"`) {
		t.Errorf("got %d %q", rec.Code, rec.Body.String())
	}
}

func TestUpstreamErrorIsLoggedWithoutAddresses(t *testing.T) {
	h, buf := setup(t, routes.Route{Container: "c", State: "running", Upstream: "127.0.0.1:1"})

	rec := do(h, "GET", "/g/collect?en=page_view", host)

	if rec.Code != http.StatusBadGateway {
		t.Fatalf("code = %d", rec.Code)
	}
	line := buf.String()
	if !strings.Contains(line, "upstream error") {
		t.Fatalf("no upstream error line: %s", line)
	}
	if strings.Contains(line, "127.0.0.1") {
		t.Errorf("upstream error line holds an address: %s", line)
	}
}

func TestLogLineHasNoIPOrQuery(t *testing.T) {
	up := newUpstream(t)
	h, buf := setup(t, routes.Route{Container: "qqmc59sw", State: "running", Upstream: up.Listener.Addr().String()})

	do(h, "GET", "/g/collect?v=2&en=page_view&uip=1.2.3.4", host)

	line := buf.String()
	for _, want := range []string{`"ga4_event":"page_view"`, `"path":"/g/collect"`, `"container":"qqmc59sw"`, `"status":200`, `"request_id":"`} {
		if !strings.Contains(line, want) {
			t.Errorf("log line missing %s: %s", want, line)
		}
	}
	for _, banned := range []string{"203.0.113.9", "1.2.3.4", "uip", "v=2"} {
		if strings.Contains(line, banned) {
			t.Errorf("log line leaks %q: %s", banned, line)
		}
	}
}

func TestIssuingDomainIs503DomainNotReady(t *testing.T) {
	up := newUpstream(t)
	h, _ := setup(t, routes.Route{Container: "c", State: "running", Upstream: strings.TrimPrefix(up.URL, "http://"), DomainState: "issuing"})

	rec := do(h, "POST", "/g/collect?en=page_view", host)

	if rec.Code != http.StatusServiceUnavailable || rec.Header().Get("Retry-After") != "30" {
		t.Fatalf("code=%d retry-after=%q", rec.Code, rec.Header().Get("Retry-After"))
	}
	if strings.TrimSpace(rec.Body.String()) != `{"error":"domain_not_ready"}` {
		t.Fatalf("body = %s", rec.Body.String())
	}
	if ok := do(h, "GET", "/healthy", host); ok.Code != http.StatusOK {
		t.Fatalf("/healthy on an issuing domain = %d", ok.Code)
	}
}

func TestLogHasTLSField(t *testing.T) {
	h, buf := setup(t, routes.Route{Container: "c", State: "running"})
	req := httptest.NewRequest("GET", "/healthy", nil)
	req.Host = host
	req.TLS = &tls.ConnectionState{}
	h.ServeHTTP(httptest.NewRecorder(), req)
	_ = do(h, "GET", "/healthy", host)

	lines := strings.Split(strings.TrimSpace(buf.String()), "\n")
	if len(lines) != 2 || !strings.Contains(lines[0], `"tls":true`) || !strings.Contains(lines[1], `"tls":false`) {
		t.Fatalf("log lines = %v", lines)
	}
}

type countingTable struct{ n map[string]int }

func (c *countingTable) Add(id string) { c.n[id]++ }

func TestHandlerCountsProxiedNotHealthyOrBlocked(t *testing.T) {
	up := newUpstream(t)
	upHost := strings.TrimPrefix(up.URL, "http://")
	counts := &countingTable{n: map[string]int{}}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host:                        {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost},
		"blocked.eu.trk.localhost":  {Container: "blocked1", State: "running", LimitState: "blocked", Upstream: upHost},
		"issuing.eu.trk.localhost":  {Container: "issuing1", State: "running", LimitState: "ok", Upstream: upHost, DomainState: "issuing"},
		"disabled.eu.trk.localhost": {Container: "disabled", State: "disabled", LimitState: "ok", Upstream: upHost},
		"paused.eu.trk.localhost":   {Container: "paused01", State: "paused", LimitState: "ok"},
		"warn.eu.trk.localhost":     {Container: "warned01", State: "running", LimitState: "grace", Upstream: upHost},
	}}
	h := NewWithCounter(tb, logx.New(io.Discard), counts)

	do(h, "GET", "/g/collect?en=page_view", host)
	do(h, "POST", "/g/collect", host)
	do(h, "GET", "/healthy", host)
	do(h, "GET", "/_gw/health", host)
	do(h, "GET", "/g/collect", "unknown.example")
	do(h, "GET", "/g/collect", "blocked.eu.trk.localhost")
	do(h, "GET", "/g/collect", "issuing.eu.trk.localhost")
	do(h, "GET", "/g/collect", "disabled.eu.trk.localhost")
	do(h, "GET", "/g/collect", "paused.eu.trk.localhost")
	do(h, "GET", "/g/collect", "warn.eu.trk.localhost")

	want := map[string]int{"qqmc59sw": 2, "warned01": 1}
	if len(counts.n) != len(want) || counts.n["qqmc59sw"] != 2 || counts.n["warned01"] != 1 {
		t.Fatalf("counts = %v, want %v", counts.n, want)
	}
}

func TestHandlerWithoutCounter(t *testing.T) {
	up := newUpstream(t)
	h, _ := setup(t, routes.Route{Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: strings.TrimPrefix(up.URL, "http://")})
	if rr := do(h, "GET", "/g/collect", host); rr.Code != 200 {
		t.Fatalf("status = %d", rr.Code)
	}
}

type recorded struct {
	id string
	e  reqlog.Entry
}

type fakeRecorder struct{ got []recorded }

func (f *fakeRecorder) Record(id string, e reqlog.Entry) { f.got = append(f.got, recorded{id, e}) }

func TestProxiedRequestIsRecorded(t *testing.T) {
	up := newUpstream(t)
	upHost := strings.TrimPrefix(up.URL, "http://")
	rec := &fakeRecorder{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{host: {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost}}}
	h := NewWithOptions(tb, logx.New(io.Discard), Options{Recorder: rec})

	do(h, "GET", "/g/collect?v=2&tid=G-ABC&en=page_view&cid=123.456", "QQMC59SW.eu.trk.localhost:443")

	if len(rec.got) != 1 {
		t.Fatalf("recorded %d entries, want 1", len(rec.got))
	}
	r := rec.got[0]
	if r.id != "qqmc59sw" || r.e.Method != "GET" || r.e.Path != "/g/collect" || r.e.Host != host || r.e.Status != 200 || r.e.Event != "page_view" {
		t.Fatalf("entry = %+v", r)
	}
	if r.e.T == 0 || r.e.Bytes == 0 || r.e.DurMs < 0 {
		t.Fatalf("missing time/bytes: %+v", r.e)
	}
	b, _ := json.Marshal(r.e)
	for _, leak := range []string{"tid", "G-ABC", "cid", "123.456", "203.0.113.9", "?"} {
		if strings.Contains(string(b), leak) {
			t.Fatalf("entry leaks %q: %s", leak, b)
		}
	}
}

func TestGatewayAnswersAreNotRecorded(t *testing.T) {
	up := newUpstream(t)
	upHost := strings.TrimPrefix(up.URL, "http://")
	rec := &fakeRecorder{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host:                       {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost},
		"blocked.eu.trk.localhost": {Container: "blocked1", State: "running", LimitState: "blocked", Upstream: upHost},
		"paused.eu.trk.localhost":  {Container: "paused01", State: "paused", LimitState: "ok"},
	}}
	h := NewWithOptions(tb, logx.New(io.Discard), Options{Recorder: rec})

	do(h, "GET", "/g/collect", "unknown.example")
	do(h, "GET", "/g/collect", "blocked.eu.trk.localhost")
	do(h, "GET", "/g/collect", "paused.eu.trk.localhost")
	do(h, "GET", "/healthy", host)
	do(h, "GET", "/_gw/health", host)

	if len(rec.got) != 0 {
		t.Fatalf("recorded %+v, want nothing", rec.got)
	}
}

func TestPreviewRouteIsNeitherCountedNorRecorded(t *testing.T) {
	up := newUpstream(t)
	upHost := strings.TrimPrefix(up.URL, "http://")
	rec := &fakeRecorder{}
	counts := &countingTable{n: map[string]int{}}
	preview := "qqmc59sw-preview.eu.trk.localhost"
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		preview: {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost, Role: "preview"},
	}}
	h := NewWithOptions(tb, logx.New(io.Discard), Options{Counter: counts, Recorder: rec})

	rr := do(h, "GET", "/gtm/debug?id=GTM-X", preview)

	if rr.Code != 200 || !strings.Contains(rr.Body.String(), "/gtm/debug") {
		t.Fatalf("preview not proxied: %d %s", rr.Code, rr.Body.String())
	}
	if len(counts.n) != 0 || len(rec.got) != 0 {
		t.Fatalf("preview traffic metered: counts=%v recorded=%v", counts.n, rec.got)
	}
}

func TestRouteRoleDecodes(t *testing.T) {
	var r routes.Route
	if err := json.Unmarshal([]byte(`{"container":"a","role":"preview"}`), &r); err != nil || r.Role != "preview" {
		t.Fatalf("role = %q, err %v", r.Role, err)
	}
}

// Stape's templates build a URL from these headers and post conversion data to it, so a
// visitor must not be able to set them. GTM's own preview header has to survive.
func TestVisitorCannotSendStapeContainerHeaders(t *testing.T) {
	var got http.Header
	up := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		got = r.Header.Clone()
	}))
	t.Cleanup(up.Close)
	h, _ := setup(t, routes.Route{Container: "qqmc59sw", State: "running", Upstream: strings.TrimPrefix(up.URL, "http://")})

	req := httptest.NewRequest(http.MethodPost, "/data", nil)
	req.Host = host
	blocked := []string{"x-gtm-identifier", "x-gtm-default-domain", "x-gtm-api-key"}
	for _, k := range blocked {
		req.Header.Add(k, "attacker.example")
		req.Header.Add(k, "second.example")
	}
	req.Header.Set("X-Gtm-Server-Preview", "preview-token")
	h.ServeHTTP(httptest.NewRecorder(), req)

	if got == nil {
		t.Fatal("request never reached the container")
	}
	for _, k := range blocked {
		if v := got.Values(k); len(v) != 0 {
			t.Errorf("%s reached the container: %q", k, v)
		}
	}
	if v := got.Get("X-Gtm-Server-Preview"); v != "preview-token" {
		t.Errorf("X-Gtm-Server-Preview = %q, want it passed through", v)
	}
}

type fakeEvents struct{ got []string }

func (f *fakeEvents) Add(id, event string) {
	if event != "" { // as events.Counter does
		f.got = append(f.got, id+" "+event)
	}
}

func TestHandlerCountsGA4Events(t *testing.T) {
	up := newUpstream(t)
	upHost := strings.TrimPrefix(up.URL, "http://")
	seen := &fakeEvents{}
	preview := "qqmc59sw-preview.eu.trk.localhost"
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host:                       {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost},
		preview:                    {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: upHost, Role: "preview"},
		"blocked.eu.trk.localhost": {Container: "blocked1", State: "running", LimitState: "blocked", Upstream: upHost},
	}}
	h := NewWithOptions(tb, logx.New(io.Discard), Options{Events: seen})

	do(h, "POST", "/g/collect?v=2&en=purchase&cid=123.456", host)
	do(h, "GET", "/g/collect?v=2", host)
	do(h, "GET", "/other?en=purchase", host)
	do(h, "GET", "/g/collect?en=purchase", preview)
	do(h, "GET", "/g/collect?en=purchase", "blocked.eu.trk.localhost")

	if len(seen.got) != 1 || seen.got[0] != "qqmc59sw purchase" {
		t.Fatalf("events = %q, want one purchase for qqmc59sw", seen.got)
	}
}

// eventsThrough sends one request through the handler and reports the events counted for
// it and the body the upstream received.
func eventsThrough(t *testing.T, role, method, target string, body io.Reader) (got []string, received []byte) {
	t.Helper()
	up := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		received, _ = io.ReadAll(r.Body)
	}))
	t.Cleanup(up.Close)
	seen := &fakeEvents{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host: {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: strings.TrimPrefix(up.URL, "http://"), Role: role},
	}}
	req := httptest.NewRequest(method, target, body)
	req.Host = host
	rec := httptest.NewRecorder()
	NewWithOptions(tb, logx.New(io.Discard), Options{Events: seen}).ServeHTTP(rec, req)
	if rec.Code != 200 {
		t.Fatalf("status = %d", rec.Code)
	}
	up.Close() // waits for the upstream handler, so received is safe to read
	return seen.got, received
}

func wantEvents(t *testing.T, got []string, names ...string) {
	t.Helper()
	want := make([]string, len(names))
	for i, n := range names {
		want[i] = "qqmc59sw " + n
	}
	if !slices.Equal(got, want) {
		t.Fatalf("events = %q, want %q", got, want)
	}
}

const batch = "en=page_view&_ee=1\r\nen=view_item&pr1=id42\nepn.value=3\r\nen=purchase&epn.value=12.50"

func TestBatchedEventsAreCountedFromTheBody(t *testing.T) {
	got, received := eventsThrough(t, "", "POST", "/g/collect?v=2&cid=1.2", strings.NewReader(batch))

	wantEvents(t, got, "page_view", "view_item", "purchase")
	if string(received) != batch {
		t.Fatalf("upstream received %q", received)
	}
}

// A body sent without a length is complete only once it has been read to its end.
func TestBatchedEventsWithoutContentLength(t *testing.T) {
	got, received := eventsThrough(t, "", "POST", "/g/collect", struct{ io.Reader }{strings.NewReader(batch)})

	wantEvents(t, got, "page_view", "view_item", "purchase")
	if string(received) != batch {
		t.Fatalf("upstream received %q", received)
	}
}

func TestQueryEventWinsOverBody(t *testing.T) {
	got, received := eventsThrough(t, "", "POST", "/g/collect?en=purchase", strings.NewReader(batch))

	wantEvents(t, got, "purchase")
	if string(received) != batch {
		t.Fatalf("upstream received %q", received)
	}
}

func TestOversizedBatchIsForwardedWholeAndCountedUpToTheCap(t *testing.T) {
	pad := strings.Repeat("x", 30<<10)
	// The third line starts inside the cap and ends past it; the fourth is wholly past it.
	body := "en=first&p=" + pad + "\nen=second&p=" + pad + "\nen=cut&p=" + pad + "\nen=beyond\n"

	got, received := eventsThrough(t, "", "POST", "/g/collect", strings.NewReader(body))

	wantEvents(t, got, "first", "second")
	if len(received) != len(body) || string(received) != body {
		t.Fatalf("upstream received %d bytes, want %d unchanged", len(received), len(body))
	}
}

func TestOneBatchCountsAtMost100Events(t *testing.T) {
	body := strings.Repeat("en=page_view\n", 100) + "en=beyond\n"

	got, received := eventsThrough(t, "", "POST", "/g/collect", strings.NewReader(body))

	wantEvents(t, got, slices.Repeat([]string{"page_view"}, 100)...)
	if string(received) != body {
		t.Fatalf("upstream received %d bytes, want %d unchanged", len(received), len(body))
	}
}

func TestGetEventIsCounted(t *testing.T) {
	got, _ := eventsThrough(t, "", "GET", "/g/collect?en=page_view", nil)
	wantEvents(t, got, "page_view")
}

func TestOtherPathsAreNotParsed(t *testing.T) {
	got, received := eventsThrough(t, "", "POST", "/data", strings.NewReader(batch))

	wantEvents(t, got)
	if string(received) != batch {
		t.Fatalf("upstream received %q", received)
	}
}

func TestPreviewBatchIsNotCounted(t *testing.T) {
	got, received := eventsThrough(t, "preview", "POST", "/g/collect", strings.NewReader(batch))

	wantEvents(t, got)
	if string(received) != batch {
		t.Fatalf("upstream received %q", received)
	}
}

// If the upstream answers before the body has all been sent, the unfinished last line is
// not a name yet.
func TestUnfinishedLastLineIsIgnored(t *testing.T) {
	b := &batchBody{ReadCloser: io.NopCloser(strings.NewReader("en=page_view\nen=purch")), length: -1}
	if _, err := b.Read(make([]byte, 64)); err != nil {
		t.Fatal(err)
	}
	if got := b.events(); !slices.Equal(got, []string{"page_view"}) {
		t.Fatalf("events = %q", got)
	}
}

// pluginOrder sends one order webhook, as the WordPress plugin does, through the handler
// to an upstream that answers with status, and reports the events counted for it.
func pluginOrder(t *testing.T, role, method, path, header string, status int) []string {
	t.Helper()
	up := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.Copy(io.Discard, r.Body)
		w.WriteHeader(status)
	}))
	t.Cleanup(up.Close)
	seen := &fakeEvents{}
	tb := &fakeTable{loaded: true, m: map[string]routes.Route{
		host: {Container: "qqmc59sw", State: "running", LimitState: "ok", Upstream: strings.TrimPrefix(up.URL, "http://"), Role: role},
	}}
	req := httptest.NewRequest(method, path, strings.NewReader(`{"event":"purchase","event_id":"purchase_358"}`))
	req.Host = host
	if header != "" {
		req.Header.Set("X-Trackr-Server-Purchase", header)
	}
	rec := httptest.NewRecorder()
	NewWithOptions(tb, logx.New(io.Discard), Options{Events: seen}).ServeHTTP(rec, req)
	if rec.Code != status {
		t.Fatalf("status = %d, want %d", rec.Code, status)
	}
	return seen.got
}

func TestServerOnlyPluginPurchaseIsCounted(t *testing.T) {
	wantEvents(t, pluginOrder(t, "", "POST", "/trackr/wp", "1", 200), "purchase")
}

// Without the header the shopper's browser reports the same order as a GA4 hit, which is
// the one counted.
func TestPluginOrderTheBrowserAlsoReportsIsNotCounted(t *testing.T) {
	wantEvents(t, pluginOrder(t, "", "POST", "/trackr/wp", "", 200))
	wantEvents(t, pluginOrder(t, "", "POST", "/trackr/wp", "0", 200))
}

// The plugin sends an order again later when the server container did not accept it.
func TestRefusedPluginPurchaseIsNotCounted(t *testing.T) {
	wantEvents(t, pluginOrder(t, "", "POST", "/trackr/wp", "1", 500))
	wantEvents(t, pluginOrder(t, "", "POST", "/trackr/wp", "1", 404))
}

func TestServerPurchaseHeaderCountsOnlyOnThePluginsWebhook(t *testing.T) {
	wantEvents(t, pluginOrder(t, "", "POST", "/data", "1", 200))
	wantEvents(t, pluginOrder(t, "", "GET", "/trackr/wp", "1", 200))
	wantEvents(t, pluginOrder(t, "preview", "POST", "/trackr/wp", "1", 200))
}
