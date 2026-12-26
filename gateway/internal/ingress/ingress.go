// Package ingress accepts the gateway's connections. Behind an edge proxy that passes TLS
// through, the peer of every connection is that proxy; a PROXY protocol header from a
// trusted peer carries the visitor's address instead.
package ingress

import (
	"errors"
	"fmt"
	stdlog "log"
	"log/slog"
	"net"
	"net/netip"
	"regexp"
	"strings"
	"sync"
	"time"

	"github.com/pires/go-proxyproto"
)

// HeaderTimeout is how long a new connection may take to send its PROXY header.
const HeaderTimeout = 5 * time.Second

// Trusted lists the peers whose PROXY headers are believed.
type Trusted []netip.Prefix

// ParseTrusted reads GW_TRUSTED_PROXIES: comma-separated addresses and CIDR ranges.
func ParseTrusted(list string) (Trusted, error) {
	var trusted Trusted
	for _, entry := range strings.Split(list, ",") {
		entry = strings.TrimSpace(entry)
		if entry == "" {
			continue
		}
		prefix, err := netip.ParsePrefix(entry)
		if err != nil {
			addr, addrErr := netip.ParseAddr(entry)
			if addrErr != nil {
				return nil, fmt.Errorf("GW_TRUSTED_PROXIES: %q is not an IP address or CIDR range", entry)
			}
			addr = addr.Unmap()
			prefix = netip.PrefixFrom(addr, addr.BitLen())
		}
		trusted = append(trusted, prefix)
	}
	return trusted, nil
}

func (t Trusted) contains(addr netip.Addr) bool {
	addr = addr.Unmap()
	for _, p := range t {
		if p.Contains(addr) {
			return true
		}
	}
	return false
}

// Listen opens a TCP listener. With trusted peers it understands the PROXY protocol: from
// a trusted peer a header is optional and its source becomes the connection's remote
// address; from any other peer a header ends the connection.
func Listen(addr string, trusted Trusted, log *slog.Logger) (net.Listener, error) {
	ln, err := net.Listen("tcp", addr)
	if err != nil || len(trusted) == 0 {
		return ln, err
	}
	return wrap(ln, trusted, log, HeaderTimeout), nil
}

func wrap(ln net.Listener, trusted Trusted, log *slog.Logger, timeout time.Duration) net.Listener {
	return &listener{
		Listener: &proxyproto.Listener{
			Listener:          ln,
			ReadHeaderTimeout: timeout,
			ConnPolicy: func(o proxyproto.ConnPolicyOptions) (proxyproto.Policy, error) {
				if peer, ok := peerOf(o.Upstream); ok && trusted.contains(peer) {
					return proxyproto.USE, nil
				}
				return proxyproto.REJECT, nil
			},
		},
		log:    log,
		logged: map[netip.Addr]bool{},
	}
}

type listener struct {
	net.Listener
	log *slog.Logger

	mu     sync.Mutex
	logged map[netip.Addr]bool
}

func (l *listener) Accept() (net.Conn, error) {
	c, err := l.Listener.Accept()
	if err != nil {
		return nil, err
	}
	if pc, ok := c.(*proxyproto.Conn); ok && pc.ProxyHeaderPolicy == proxyproto.REJECT {
		return &untrustedConn{Conn: pc, peer: pc.Raw().RemoteAddr(), refused: l.refused}, nil
	}
	return c, nil
}

// refused logs a peer whose header was refused, once. Only a private or loopback address is
// logged: that is our own infrastructure, and naming it is how a wrong GW_TRUSTED_PROXIES
// is found. A public address could be a visitor's.
func (l *listener) refused(peer netip.Addr) {
	if !peer.IsPrivate() && !peer.IsLoopback() {
		return
	}
	l.mu.Lock()
	seen := l.logged[peer]
	l.logged[peer] = true
	l.mu.Unlock()
	if !seen {
		l.log.Warn("PROXY header refused; if this peer is the edge proxy, add it to GW_TRUSTED_PROXIES", "peer", peer.String())
	}
}

// untrustedConn reports a refused header. The read error itself makes the server close
// the connection.
type untrustedConn struct {
	net.Conn
	peer    net.Addr
	refused func(netip.Addr)
}

func (c *untrustedConn) Read(b []byte) (int, error) {
	n, err := c.Conn.Read(b)
	if errors.Is(err, proxyproto.ErrSuperfluousProxyHeader) {
		if peer, ok := peerOf(c.peer); ok {
			c.refused(peer)
		}
	}
	return n, err
}

func peerOf(a net.Addr) (netip.Addr, bool) {
	tcp, ok := a.(*net.TCPAddr)
	if !ok {
		return netip.Addr{}, false
	}
	addr := tcp.AddrPort().Addr().Unmap()
	return addr, addr.IsValid()
}

// ErrorLog is for http.Server.ErrorLog. net/http puts the client's address in its messages
// (failed TLS handshakes, panics), so every address is taken out before logging.
func ErrorLog(log *slog.Logger) *stdlog.Logger {
	return stdlog.New(errorWriter{log}, "", 0)
}

type errorWriter struct{ log *slog.Logger }

func (w errorWriter) Write(p []byte) (int, error) {
	w.log.Warn("http server", "err", ScrubAddresses(strings.TrimSpace(string(p))))
	return len(p), nil
}

var addressLike = regexp.MustCompile(`\[[0-9A-Fa-f:.]+(?:%[\w.-]+)?\](?::\d+)?|[0-9A-Fa-f:.]*[:.][0-9A-Fa-f:.]*(?:%[\w.-]+)?`)

// ScrubAddresses replaces every IP address (with or without a port) in s, so an error
// text can be logged without saying who connected.
func ScrubAddresses(s string) string {
	return addressLike.ReplaceAllStringFunc(s, func(m string) string {
		// The match may end in punctuation that follows the address.
		for _, addr := range []string{m, strings.TrimRight(m, ":.")} {
			if isAddress(addr) {
				return "[address]" + m[len(addr):]
			}
		}
		return m
	})
}

func isAddress(s string) bool {
	if _, err := netip.ParseAddrPort(s); err == nil {
		return true
	}
	_, err := netip.ParseAddr(strings.Trim(s, "[]"))
	return err == nil
}
