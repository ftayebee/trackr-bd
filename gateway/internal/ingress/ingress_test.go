package ingress

import (
	"bufio"
	"bytes"
	"crypto/tls"
	"fmt"
	"io"
	"log/slog"
	"net"
	"net/http"
	"net/http/httptest"
	"net/netip"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/pires/go-proxyproto"

	"trackr/gateway/internal/logx"
)

const visitor = "203.0.113.9"

// syncBuffer is a log target the server's goroutines may write to during a test.
type syncBuffer struct {
	mu  sync.Mutex
	buf bytes.Buffer
}

func (b *syncBuffer) Write(p []byte) (int, error) {
	b.mu.Lock()
	defer b.mu.Unlock()
	return b.buf.Write(p)
}

func (b *syncBuffer) String() string {
	b.mu.Lock()
	defer b.mu.Unlock()
	return b.buf.String()
}

func trust(t *testing.T, list string) Trusted {
	t.Helper()
	tr, err := ParseTrusted(list)
	if err != nil {
		t.Fatal(err)
	}
	return tr
}

// serve answers every request with the client address the handler sees.
func serve(t *testing.T, trusted string, timeout time.Duration, tlsConfig *tls.Config) (string, *syncBuffer) {
	t.Helper()
	raw, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	logs := &syncBuffer{}
	log := logx.New(logs)
	srv := &http.Server{
		TLSConfig: tlsConfig,
		ErrorLog:  ErrorLog(log),
		Handler: http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			if r.URL.Path == "/panic" {
				panic("boom")
			}
			host, _, _ := net.SplitHostPort(r.RemoteAddr)
			_, _ = io.WriteString(w, host)
		}),
	}
	ln := wrap(raw, trust(t, trusted), log, timeout)
	if tlsConfig != nil {
		go func() { _ = srv.ServeTLS(ln, "", "") }()
	} else {
		go func() { _ = srv.Serve(ln) }()
	}
	t.Cleanup(func() { _ = srv.Close() })
	return raw.Addr().String(), logs
}

func header(t *testing.T, version byte, source string) []byte {
	t.Helper()
	b, err := proxyproto.HeaderProxyFromAddrs(version,
		net.TCPAddrFromAddrPort(netip.MustParseAddrPort(source)),
		net.TCPAddrFromAddrPort(netip.MustParseAddrPort("192.0.2.1:443"))).Format()
	if err != nil {
		t.Fatal(err)
	}
	return b
}

// get sends prefix and then one request, and returns the body ("" and the error when the
// connection ends without an answer).
func get(t *testing.T, addr string, prefix []byte, path string) (string, error) {
	t.Helper()
	c, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(5 * time.Second))
	_, _ = c.Write(append(prefix[:len(prefix):len(prefix)], fmt.Sprintf("GET %s HTTP/1.1\r\nHost: x\r\nConnection: close\r\n\r\n", path)...))
	return answer(c)
}

func answer(c net.Conn) (string, error) {
	res, err := http.ReadResponse(bufio.NewReader(c), nil)
	if err != nil {
		return "", err
	}
	defer res.Body.Close()
	body, err := io.ReadAll(res.Body)
	return string(body), err
}

func eventually(t *testing.T, cond func() bool, msg string) {
	t.Helper()
	for end := time.Now().Add(5 * time.Second); !cond(); time.Sleep(5 * time.Millisecond) {
		if time.Now().After(end) {
			t.Fatal(msg)
		}
	}
}

func TestParseTrusted(t *testing.T) {
	got := trust(t, " 172.18.0.1, 10.0.0.0/8 ,, fd00::/8")
	for addr, want := range map[string]bool{
		"172.18.0.1": true, "::ffff:172.18.0.1": true, "172.18.0.2": false,
		"10.200.1.1": true, "fd00::5": true, "203.0.113.9": false,
	} {
		if got.contains(netip.MustParseAddr(addr)) != want {
			t.Errorf("%s: trusted = %v, want %v", addr, !want, want)
		}
	}
	if len(trust(t, " , ")) != 0 {
		t.Error("a blank list must trust nobody")
	}
}

func TestParseTrustedRejectsInvalidEntries(t *testing.T) {
	for _, bad := range []string{"172.18.0.0/33", "traefik", "172.18.0.1;10.0.0.1"} {
		_, err := ParseTrusted("10.0.0.1," + bad)
		if err == nil || !strings.Contains(err.Error(), "GW_TRUSTED_PROXIES") || !strings.Contains(err.Error(), bad) {
			t.Errorf("%q: error = %v, want one naming the variable and the entry", bad, err)
		}
	}
}

func TestTrustedPeerHeaderSetsTheRemoteAddress(t *testing.T) {
	addr, logs := serve(t, "127.0.0.1", time.Second, nil)
	for _, tc := range []struct {
		version byte
		source  string
		want    string
	}{
		{1, visitor + ":4000", visitor},
		{2, visitor + ":4000", visitor},
	} {
		body, err := get(t, addr, header(t, tc.version, tc.source), "/")
		if err != nil || body != tc.want {
			t.Errorf("v%d: handler saw %q (%v), want %q", tc.version, body, err, tc.want)
		}
	}
	if strings.Contains(logs.String(), visitor) {
		t.Errorf("visitor address in the log: %s", logs)
	}
}

func TestTrustedPeerWithoutAHeaderIsServed(t *testing.T) {
	addr, _ := serve(t, "127.0.0.0/8", time.Second, nil)
	if body, err := get(t, addr, nil, "/"); err != nil || body != "127.0.0.1" {
		t.Fatalf("got %q (%v), want the peer's own address", body, err)
	}
}

func TestUntrustedPeerWithoutAHeaderIsServed(t *testing.T) {
	addr, _ := serve(t, "10.0.0.1", time.Second, nil)
	if body, err := get(t, addr, nil, "/"); err != nil || body != "127.0.0.1" {
		t.Fatalf("got %q (%v), want the peer's own address", body, err)
	}
}

func TestUntrustedPeerHeaderEndsTheConnectionAndIsLoggedOnce(t *testing.T) {
	addr, logs := serve(t, "10.0.0.1", time.Second, nil)
	for _, version := range []byte{1, 2, 2} {
		if body, err := get(t, addr, header(t, version, visitor+":4000"), "/"); err == nil {
			t.Errorf("v%d: got an answer %q, want the connection closed", version, body)
		}
	}
	if n := strings.Count(logs.String(), "PROXY header refused"); n != 1 {
		t.Errorf("logged %d times, want once: %s", n, logs)
	}
	if !strings.Contains(logs.String(), `"peer":"127.0.0.1"`) {
		t.Errorf("the refused peer is not named: %s", logs)
	}
	if strings.Contains(logs.String(), visitor) {
		t.Errorf("visitor address in the log: %s", logs)
	}
}

func TestRefusedPublicPeerIsNotLogged(t *testing.T) {
	logs := &syncBuffer{}
	l := &listener{log: logx.New(logs), logged: map[netip.Addr]bool{}}
	l.refused(netip.MustParseAddr(visitor))
	if logs.String() != "" {
		t.Fatalf("logged %s", logs)
	}
	for _, peer := range []string{"172.18.0.1", "fd00::1", "127.0.0.1"} {
		l.refused(netip.MustParseAddr(peer))
		if !strings.Contains(logs.String(), `"`+peer+`"`) {
			t.Errorf("%s was not logged", peer)
		}
	}
}

func TestHeaderWaitIsLimited(t *testing.T) {
	addr, _ := serve(t, "127.0.0.1", 50*time.Millisecond, nil)
	c, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(5 * time.Second))
	time.Sleep(300 * time.Millisecond)
	_, _ = c.Write(append(header(t, 2, visitor+":4000"), "GET / HTTP/1.1\r\nHost: x\r\nConnection: close\r\n\r\n"...))
	if body, _ := answer(c); strings.Contains(body, visitor) {
		t.Fatalf("a header after the time limit was used: %q", body)
	}
	if HeaderTimeout != 5*time.Second {
		t.Fatalf("HeaderTimeout = %s, want 5s", HeaderTimeout)
	}
}

func TestSilentConnectionDoesNotHoldUpOthers(t *testing.T) {
	addr, _ := serve(t, "127.0.0.1", 5*time.Second, nil)
	silent, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer silent.Close()
	start := time.Now()
	if _, err := get(t, addr, header(t, 2, visitor+":4000"), "/"); err != nil || time.Since(start) > 2*time.Second {
		t.Fatalf("second connection: %v after %s", err, time.Since(start))
	}
}

func testCertificate(t *testing.T) *tls.Config {
	t.Helper()
	s := httptest.NewUnstartedServer(nil)
	s.StartTLS()
	defer s.Close()
	return &tls.Config{Certificates: s.TLS.Certificates}
}

func TestHeaderBeforeTLS(t *testing.T) {
	addr, _ := serve(t, "127.0.0.1", time.Second, testCertificate(t))
	c, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(5 * time.Second))
	_, _ = c.Write(header(t, 2, "[2001:db8::9]:4000"))
	tc := tls.Client(c, &tls.Config{InsecureSkipVerify: true}) // a throwaway test certificate
	_, _ = io.WriteString(tc, "GET / HTTP/1.1\r\nHost: x\r\nConnection: close\r\n\r\n")
	if body, err := answer(tc); err != nil || body != "2001:db8::9" {
		t.Fatalf("handler saw %q (%v)", body, err)
	}
}

// net/http itself logs the client address when a TLS handshake fails or a handler panics.
func TestServerErrorsHaveNoVisitorAddress(t *testing.T) {
	addr, logs := serve(t, "127.0.0.1", time.Second, testCertificate(t))
	c, err := net.Dial("tcp", addr)
	if err != nil {
		t.Fatal(err)
	}
	_, _ = c.Write(append(header(t, 2, visitor+":4000"), "this is not TLS at all\r\n\r\n"...))
	_ = c.Close()
	eventually(t, func() bool { return strings.Contains(logs.String(), "TLS handshake error") }, "handshake error was not logged")

	plain, plainLogs := serve(t, "127.0.0.1", time.Second, nil)
	_, _ = get(t, plain, header(t, 2, "[2001:db8::9]:4000"), "/panic")
	eventually(t, func() bool { return strings.Contains(plainLogs.String(), "boom") }, "panic was not logged")

	if all := logs.String() + plainLogs.String(); strings.Contains(all, visitor) || strings.Contains(all, "2001:db8::9") {
		t.Fatalf("visitor address in the log: %s", all)
	}
}

func TestErrorLogRemovesAddresses(t *testing.T) {
	logs := &syncBuffer{}
	msg := "http: TLS handshake error from [2001:db8::9%eth0]:55: read tcp 172.18.0.2:8743->203.0.113.9:5555: i/o timeout at server.go:2009 +0x1f, 2001:db8:: too"
	ErrorLog(logx.New(logs)).Print(msg)
	got := logs.String()
	for _, leak := range []string{"2001:db8", "203.0.113.9", "172.18.0.2"} {
		if strings.Contains(got, leak) {
			t.Errorf("%s in %s", leak, got)
		}
	}
	for _, kept := range []string{"TLS handshake error", "i/o timeout", "server.go:2009", `"level":"` + slog.LevelWarn.String()} {
		if !strings.Contains(got, kept) {
			t.Errorf("%s missing from %s", kept, got)
		}
	}
}
