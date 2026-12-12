// Package proxy is the gateway's request path: Host lookup, state gates, and the
// reverse proxy to the container's sGTM upstream.
package proxy

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"log/slog"
	"net/http"
	"net/http/httputil"
	"net/url"
	"strings"
	"time"

	"trackr/gateway/internal/routes"
)

// Lookuper is the read side of routes.Table.
type Lookuper interface {
	Lookup(host string) (routes.Route, bool)
	Loaded() bool
}

const requestIDHeader = "X-Gw-Request-Id"

type ctxKey struct{}

type target struct {
	upstream  *url.URL
	requestID string
}

// Counter records one request for a container (usage.Counter in production).
type Counter interface{ Add(publicID string) }

type handler struct {
	table   Lookuper
	log     *slog.Logger
	rp      *httputil.ReverseProxy
	counter Counter
}

func New(t Lookuper, log *slog.Logger) http.Handler {
	return NewWithCounter(t, log, nil)
}

// NewWithCounter counts every request that reaches a container's upstream: not the
// gateway's own answers (health, unknown host, blocked, disabled, not ready).
func NewWithCounter(t Lookuper, log *slog.Logger, c Counter) http.Handler {
	h := &handler{table: t, log: log, counter: c}
	h.rp = &httputil.ReverseProxy{
		Rewrite: func(pr *httputil.ProxyRequest) {
			tg := pr.In.Context().Value(ctxKey{}).(target)
			pr.SetURL(tg.upstream)
			pr.SetXForwarded()
			pr.Out.Host = pr.In.Host // sGTM sets first-party cookies for the host the browser used
			pr.Out.Header.Set(requestIDHeader, tg.requestID)
		},
		FlushInterval: -1,
		ErrorHandler: func(w http.ResponseWriter, r *http.Request, err error) {
			log.Warn("upstream error", "host", routes.NormalizeHost(r.Host), "err", err)
			writeJSON(w, http.StatusBadGateway, map[string]string{"error": "upstream_unavailable"})
		},
	}
	return h
}

func (h *handler) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	if r.URL.Path == "/_gw/health" {
		if !h.table.Loaded() {
			http.Error(w, "not ready", http.StatusServiceUnavailable)
			return
		}
		_, _ = w.Write([]byte("ok\n"))
		return
	}

	start := time.Now()
	reqID := newRequestID()
	w.Header().Set(requestIDHeader, reqID)
	rec := &statusRecorder{ResponseWriter: w, status: http.StatusOK}
	route, found := h.table.Lookup(r.Host)
	defer func() { h.logRequest(r, route, reqID, rec, start) }()

	switch {
	case !h.table.Loaded():
		w.Header().Set("Retry-After", "5")
		writeJSON(rec, http.StatusServiceUnavailable, map[string]string{"error": "gateway_starting"})
	case !found:
		http.Error(rec, "unknown host", http.StatusMisdirectedRequest)
	case r.URL.Path == "/healthy":
		_, _ = rec.Write([]byte("ok\n"))
	case route.DomainState == "issuing":
		w.Header().Set("Retry-After", "30")
		writeJSON(rec, http.StatusServiceUnavailable, map[string]string{"error": "domain_not_ready"})
	case route.LimitState == "blocked":
		writeJSON(rec, http.StatusForbidden, map[string]string{"error": "container_blocked"})
	case route.State == "disabled":
		writeJSON(rec, http.StatusForbidden, map[string]string{"error": "container_disabled"})
	case route.State != "running" || route.Upstream == "":
		w.Header().Set("Retry-After", "30")
		writeJSON(rec, http.StatusServiceUnavailable, map[string]string{"error": "container_not_running", "state": route.State})
	default:
		if h.counter != nil {
			h.counter.Add(route.Container)
		}
		ctx := context.WithValue(r.Context(), ctxKey{}, target{
			upstream:  &url.URL{Scheme: "http", Host: route.Upstream},
			requestID: reqID,
		})
		h.rp.ServeHTTP(rec, r.WithContext(ctx))
	}
}

// logRequest writes one line per request. It never records the client IP or the
// query string; the GA4 event name is the only value taken from the query.
func (h *handler) logRequest(r *http.Request, route routes.Route, reqID string, rec *statusRecorder, start time.Time) {
	attrs := []slog.Attr{
		slog.String("request_id", reqID),
		slog.String("host", routes.NormalizeHost(r.Host)),
		slog.String("container", route.Container),
		slog.String("method", r.Method),
		slog.String("path", r.URL.Path),
		slog.Int("status", rec.status),
		slog.Int64("bytes", rec.bytes),
		slog.Float64("duration_ms", float64(time.Since(start).Microseconds())/1000),
		slog.Bool("tls", r.TLS != nil),
	}
	if strings.HasSuffix(r.URL.Path, "/g/collect") {
		if en := r.URL.Query().Get("en"); en != "" {
			attrs = append(attrs, slog.String("ga4_event", en))
		}
	}
	h.log.LogAttrs(r.Context(), slog.LevelInfo, "request", attrs...)
}

func newRequestID() string {
	b := make([]byte, 16)
	_, _ = rand.Read(b)
	return hex.EncodeToString(b)
}

func writeJSON(w http.ResponseWriter, status int, body any) {
	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(body)
}

type statusRecorder struct {
	http.ResponseWriter
	status      int
	bytes       int64
	wroteHeader bool
}

func (s *statusRecorder) WriteHeader(code int) {
	if !s.wroteHeader {
		s.status, s.wroteHeader = code, true
	}
	s.ResponseWriter.WriteHeader(code)
}

func (s *statusRecorder) Write(b []byte) (int, error) {
	s.wroteHeader = true
	n, err := s.ResponseWriter.Write(b)
	s.bytes += int64(n)
	return n, err
}

// Unwrap lets http.ResponseController reach Flush on the real writer.
func (s *statusRecorder) Unwrap() http.ResponseWriter { return s.ResponseWriter }
