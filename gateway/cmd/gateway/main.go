// Command gateway is the tracking data plane: it routes requests by Host to each
// container's sGTM runtime using the map the control plane publishes to Redis.
package main

import (
	"context"
	"errors"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"strconv"
	"syscall"
	"time"

	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/logx"
	"trackr/gateway/internal/proxy"
	"trackr/gateway/internal/routes"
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
	go syncer.Run(ctx)

	srv := &http.Server{
		Addr:              listen,
		Handler:           proxy.New(table, log),
		ReadHeaderTimeout: 10 * time.Second,
		IdleTimeout:       120 * time.Second,
	}
	errc := make(chan error, 1)
	go func() { errc <- srv.ListenAndServe() }()
	log.Info("gateway listening", "addr", listen, "hosts", table.Len())

	select {
	case err := <-errc:
		return err
	case <-ctx.Done():
	}
	log.Info("shutting down", "drain", "10s")
	shutdownCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()
	return srv.Shutdown(shutdownCtx)
}

func env(key, def string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return def
}
