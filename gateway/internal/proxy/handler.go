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

	"trackr/gateway/internal/reqlog"
	"trackr/gateway/internal/routes"
)

// Lookuper is the read side of routes.Table.
type Lookuper interface {
	Lookup(host string) (routes.Route, bool)
	Loaded() bool
}

const requestIDHeader = "X-Gw-Request-Id"

// containerHeaders are set by Stape's own edge, never by a visitor. Templates written for
// Stape send conversion data to the host these name, so they are dropped from requests.
var containerHeaders = []string{"X-Gtm-Identifier", "X-Gtm-Default-Domain", "X-Gtm-Api-Key"}

type ctxKey struct{}

type target struct {
	upstream  *url.URL
	requestID string
}

// Counter records one request for a container (usage.Counter in production).
type Counter interface{ Add(publicID string) }

// EventCounter counts one GA4 event name for a container (events.Counter in production).
type EventCounter interface{ Add(publicID, event string) }

// Recorder keeps a privacy-safe entry per proxied request (reqlog.Log in production).
type Recorder interface {
	Record(publicID string, e reqlog.Entry)
}

// Options are the optional per-request side effects. All see only requests that reach
// a container's tagging upstream: not the gateway's own answers (health, unknown host,
// blocked, disabled, not ready) and not preview traffic.
type Options struct {
	Counter  Counter
	Events   EventCounter
	Recorder Recorder
}

type handler struct {
	table    Lookuper
	log      *slog.Logger
	rp       *httputil.ReverseProxy
	counter  Counter
	events   EventCounter
	recorder Recorder
}

func New(t Lookuper, log *slog.Logger) http.Handler {
	return NewWithOptions(t, log, Options{})
}

// NewWithCounter counts every request that reaches a container's tagging upstream.
func NewWithCounter(t Lookuper, log *slog.Logger, c Counter) http.Handler {
	return NewWithOptions(t, log, Options{Counter: c})
}

func NewWithOptions(t Lookuper, log *slog.Logger, opts Options) http.Handler {
	h := &handler{table: t, log: log, counter: opts.Counter, events: opts.Events, recorder: opts.Recorder}
	h.rp = &httputil.ReverseProxy{
		Rewrite: func(pr *httputil.ProxyRequest) {
			tg := pr.In.Context().Value(ctxKey{}).(target)
			pr.SetURL(tg.upstream)
			pr.SetXForwarded()
			pr.Out.Host = pr.In.Host // sGTM sets first-party cookies for the host the browser used
			for _, k := range containerHeaders {
				pr.Out.Header.Del(k)
			}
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
		metered := route.Role != "preview"
		if metered && h.counter != nil {
			h.counter.Add(route.Container)
		}
		ctx := context.WithValue(r.Context(), ctxKey{}, target{
			upstream:  &url.URL{Scheme: "http", Host: route.Upstream},
			requestID: reqID,
		})
		out := r.WithContext(ctx)
		var batch *batchBody
		if metered && h.events != nil && r.Method == http.MethodPost && isCollect(r) && r.Body != nil && r.Body != http.NoBody {
			batch = &batchBody{ReadCloser: r.Body, length: r.ContentLength}
			out.Body = batch
		}
		h.rp.ServeHTTP(rec, out)
		if metered && h.events != nil {
			h.countEvents(route.Container, r, batch)
		}
		if metered && h.recorder != nil {
			h.recorder.Record(route.Container, reqlog.Entry{
				T:      start.UnixMilli(),
				Method: r.Method,
				Path:   r.URL.Path,
				Host:   routes.NormalizeHost(r.Host),
				Status: rec.status,
				DurMs:  float64(time.Since(start).Microseconds()) / 1000,
				Bytes:  rec.bytes,
				Event:  ga4Event(r),
			})
		}
	}
}

// countEvents counts the event names of one hit: the query `en`, or, for a batched POST,
// the `en` of each body line.
func (h *handler) countEvents(publicID string, r *http.Request, batch *batchBody) {
	if en := ga4Event(r); en != "" {
		h.events.Add(publicID, en)
		return
	}
	if batch != nil {
		for _, en := range batch.events() {
			h.events.Add(publicID, en)
		}
	}
}

func isCollect(r *http.Request) bool { return strings.HasSuffix(r.URL.Path, "/g/collect") }

// ga4Event is the query `en` of a /g/collect hit. The event name, from the query or from a
// batch body (batchBody), is the only value kept of what a visitor sends in either.
func ga4Event(r *http.Request) string {
	if !isCollect(r) {
		return ""
	}
	return r.URL.Query().Get("en")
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
	if en := ga4Event(r); en != "" {
		attrs = append(attrs, slog.String("ga4_event", en))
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
