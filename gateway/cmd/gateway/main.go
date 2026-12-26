// Command gateway is the tracking data plane: it routes requests by Host to each
// container's sGTM runtime using the map the control plane publishes to Redis.
package main

import (
	"context"
	"encoding/base64"
	"errors"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"strconv"
	"strings"
	"syscall"
	"time"

	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/ask"
	"trackr/gateway/internal/edge"
	"trackr/gateway/internal/events"
	"trackr/gateway/internal/geo"
	"trackr/gateway/internal/ingress"
	"trackr/gateway/internal/logx"
	"trackr/gateway/internal/proxy"
	"trackr/gateway/internal/reqlog"
	"trackr/gateway/internal/routes"
	"trackr/gateway/internal/tlsmgr"
	"trackr/gateway/internal/tlsstore"
	"trackr/gateway/internal/usage"
)

func main() {
	log := logx.New(os.Stdout)
	if err := run(log); err != nil {
		log.Error("gateway stopped", "err", err)
		os.Exit(1)
	}
}

func run(log *slog.Logger) error {
	listen := env("GW_LISTEN", ":8780")
	redisAddr := env("GW_REDIS_ADDR", "127.0.0.1:6379")
	redisDB, err := strconv.Atoi(env("GW_REDIS_DB", "2"))
	if err != nil {
		return errors.New("GW_REDIS_DB must be a number")
	}
	resync, err := time.ParseDuration(env("GW_RESYNC_INTERVAL", "60s"))
	if err != nil || resync <= 0 {
		return errors.New("GW_RESYNC_INTERVAL must be a positive duration, e.g. 60s")
	}
	// Peers allowed to say, in a PROXY protocol header, who the visitor is.
	trusted, err := ingress.ParseTrusted(os.Getenv("GW_TRUSTED_PROXIES"))
	if err != nil {
		return err
	}
	traefik, err := traefikOptions(len(trusted) > 0, log)
	if err != nil {
		return err
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	rdb := redis.NewClient(&redis.Options{Addr: redisAddr, DB: redisDB})
	defer rdb.Close()

	table := routes.NewTable()
	syncer := routes.NewSyncer(rdb, table, log, resync)

	// Do not accept traffic until a full map is loaded.
	for {
		err := syncer.LoadAll(ctx)
		if err == nil {
			break
		}
		log.Warn("waiting for routes", "redis", redisAddr, "db", redisDB, "err", err)
		select {
		case <-ctx.Done():
			return nil
		case <-time.After(2 * time.Second):
		}
	}
	// Usage metering: request and GA4 event counts flush to Redis every 5 s. Their context
	// outlives the servers' drain so requests finishing during shutdown are still counted,
	// then flushed once more.
	const meterEvery = 5 * time.Second
	meter := usage.New(rdb, time.Now)
	meterCtx, meterStop := context.WithCancel(context.Background())
	meterDone := make(chan struct{})
	go func() {
		meter.Run(meterCtx, meterEvery, func(err error) { log.Warn("usage flush failed; counts kept for retry", "err", err) })
		close(meterDone)
	}()
	defer func() { meterStop(); <-meterDone }()

	eventCounts := events.New(rdb, time.Now)
	eventsDone := make(chan struct{})
	go func() {
		eventCounts.Run(meterCtx, meterEvery, func(err error) { log.Warn("event count flush failed; counts kept for retry", "err", err) })
		close(eventsDone)
	}()
	defer func() { meterStop(); <-eventsDone }()

	// Request log: privacy-safe entries per container, flushed every 2 s into capped
	// Redis lists the control plane serves to customers. Best-effort: failures drop entries.
	reqLog := reqlog.New(rdb)
	reqLogCtx, reqLogStop := context.WithCancel(context.Background())
	reqLogDone := make(chan struct{})
	go func() {
		reqLog.Run(reqLogCtx, 2*time.Second, func(err error) { log.Warn("request log flush failed; entries dropped", "err", err) })
		close(reqLogDone)
	}()
	defer func() { reqLogStop(); <-reqLogDone }()

	opts := proxy.Options{Counter: meter, Events: eventCounts, Recorder: reqLog}
	if path := os.Getenv("GW_GEOIP_DB"); path != "" {
		locations := geo.Open(path, log)
		go locations.Run(ctx, geo.CheckEvery)
		opts.Locations = locations
	}
	handler := proxy.NewWithOptions(table, log, opts)
	httpHandler := handler
	var servers []*http.Server
	errc := make(chan error, 3) // http, tls and ask servers

	// TLS is on when an ACME directory is configured; otherwise this is the Phase 2 gateway.
	if dir := os.Getenv("GW_ACME_DIRECTORY"); dir != "" {
		mgr, err := newTLSManager(rdb, table, log, dir)
		if err != nil {
			return err
		}
		defer mgr.Close()
		syncer.OnTLSReset = func() {
			if err := mgr.Reset(context.Background()); err != nil {
				log.Error("tls reset failed", "err", err)
			}
		}
		httpHandler = mgr.HTTPHandler(handler)

		tlsListen := env("GW_TLS_LISTEN", ":8743")
		tlsLn, err := ingress.Listen(tlsListen, trusted, log)
		if err != nil {
			return err
		}
		tlsSrv := &http.Server{
			Handler:           handler,
			ErrorLog:          ingress.ErrorLog(log),
			TLSConfig:         mgr.TLSConfig(),
			ReadHeaderTimeout: 10 * time.Second,
			IdleTimeout:       120 * time.Second,
		}
		servers = append(servers, tlsSrv)
		go func() { errc <- tlsSrv.ServeTLS(tlsLn, "", "") }()
		log.Info("gateway listening (tls)", "addr", tlsListen, "acme", dir)
	}
	go syncer.Run(ctx)

	// Internal listener for an edge proxy that owns ports 80/443 on a shared server. Keep
	// it off the public network.
	//   /         on-demand TLS "ask" for an edge that terminates TLS (Caddy)
	//   /traefik  Traefik dynamic config: TLS passthrough for every approved host
	//             (only when GW_TRAEFIK_TLS_ADDRESS is set)
	if askListen := os.Getenv("GW_ASK_LISTEN"); askListen != "" {
		mux := http.NewServeMux()
		mux.Handle("/", ask.Handler(table))
		if traefik.Address != "" {
			mux.Handle("/traefik", edge.TraefikHandler(table, traefik))
		}
		askSrv := &http.Server{
			Addr:              askListen,
			Handler:           mux,
			ReadHeaderTimeout: 5 * time.Second,
		}
		servers = append(servers, askSrv)
		go func() { errc <- askSrv.ListenAndServe() }()
		log.Info("gateway listening (tls ask)", "addr", askListen)
	}

	ln, err := ingress.Listen(listen, trusted, log)
	if err != nil {
		return err
	}
	srv := &http.Server{
		Handler:           httpHandler,
		ErrorLog:          ingress.ErrorLog(log),
		ReadHeaderTimeout: 10 * time.Second,
		IdleTimeout:       120 * time.Second,
	}
	servers = append(servers, srv)
	go func() { errc <- srv.Serve(ln) }()
	log.Info("gateway listening", "addr", listen, "hosts", table.Len())

	select {
	case err := <-errc:
		return err
	case <-ctx.Done():
	}
	log.Info("shutting down", "drain", "10s")
	shutdownCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()
	var errs []error
	for _, s := range servers {
		errs = append(errs, s.Shutdown(shutdownCtx))
	}
	return errors.Join(errs...)
}

// traefikOptions reads the GW_TRAEFIK_* variables.
func traefikOptions(trustsProxies bool, log *slog.Logger) (edge.TraefikOptions, error) {
	opt := edge.TraefikOptions{
		EntryPoint:    env("GW_TRAEFIK_ENTRYPOINT", "websecure"),
		Address:       os.Getenv("GW_TRAEFIK_TLS_ADDRESS"),
		Skip:          strings.Split(os.Getenv("GW_TRAEFIK_SKIP_SUFFIXES"), ","),
		ProxyProtocol: os.Getenv("GW_TRAEFIK_PROXY_PROTOCOL") == "1",
		StaticRule:    os.Getenv("GW_TRAEFIK_STATIC_RULE"),
	}
	if opt.ProxyProtocol && !trustsProxies {
		// Without PROXY support on the listeners every tracking connection would fail.
		log.Error("GW_TRAEFIK_PROXY_PROTOCOL ignored: GW_TRUSTED_PROXIES is empty")
		opt.ProxyProtocol = false
	}
	return opt, edge.CheckStaticRule(opt.StaticRule)
}

func newTLSManager(rdb *redis.Client, table *routes.Table, log *slog.Logger, directory string) (*tlsmgr.Manager, error) {
	key, err := base64.StdEncoding.DecodeString(os.Getenv("GW_TLS_STORAGE_KEY"))
	if err != nil || len(key) != 32 {
		return nil, errors.New("GW_TLS_STORAGE_KEY must be 32 random bytes, base64-encoded (TLS will not start without it)")
	}
	store, err := tlsstore.New(rdb, key, "gw:tls:")
	if err != nil {
		return nil, err
	}
	return tlsmgr.New(tlsmgr.Config{
		Directory:       directory,
		DirectoryCAFile: os.Getenv("GW_ACME_CA_FILE"),
		Email:           env("GW_ACME_EMAIL", "ops@trackr.localhost"),
		TLSALPNOnly:     os.Getenv("GW_ACME_TLS_ALPN_ONLY") == "1",
		Store:           store,
		Redis:           rdb,
		Table:           table,
		Log:             log,
	})
}

func env(key, def string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return def
}
