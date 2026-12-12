package routes

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"slices"
	"sync/atomic"
	"time"

	"github.com/redis/go-redis/v9"
)

// Bus contract with the control plane (Laravel's GatewayRoutes / RedisRouteBus).
const (
	KeyRoutes     = "gw:routes"
	KeySchema     = "gw:schema"
	Channel       = "cfg:updates"
	SchemaVersion = "2" // what the control plane writes now

	// TLSResetMessage on Channel tells gateways to drop every cached certificate.
	TLSResetMessage = "tls-reset"
	reloadAll       = "*"
)

var ErrSchemaMismatch = errors.New("gateway bus schema mismatch")

// SupportedSchemas are the bus schema versions this gateway reads.
var SupportedSchemas = []string{"1", "2"}

// Syncer loads the full map from Redis and follows single-host updates on the
// pub/sub channel. While Redis is unreachable the last good map keeps serving.
type Syncer struct {
	rdb    *redis.Client
	table  *Table
	log    *slog.Logger
	resync time.Duration

	minBackoff, maxBackoff time.Duration
	subscribed             atomic.Bool

	// OnTLSReset, if set, runs when the control plane publishes TLSResetMessage.
	OnTLSReset func()
}

func NewSyncer(rdb *redis.Client, t *Table, log *slog.Logger, resync time.Duration) *Syncer {
	return &Syncer{rdb: rdb, table: t, log: log, resync: resync, minBackoff: 500 * time.Millisecond, maxBackoff: 10 * time.Second}
}

// LoadAll replaces the whole table with the contents of gw:routes.
func (s *Syncer) LoadAll(ctx context.Context) error {
	schema, err := s.rdb.Get(ctx, KeySchema).Result()
	if errors.Is(err, redis.Nil) {
		return fmt.Errorf("%w: %s is not set (run `php artisan gateway:sync`)", ErrSchemaMismatch, KeySchema)
	}
	if err != nil {
		return fmt.Errorf("read %s: %w", KeySchema, err)
	}
	if !slices.Contains(SupportedSchemas, schema) {
		return fmt.Errorf("%w: got %q, this gateway speaks %v", ErrSchemaMismatch, schema, SupportedSchemas)
	}

	raw, err := s.rdb.HGetAll(ctx, KeyRoutes).Result()
	if err != nil {
		return fmt.Errorf("read %s: %w", KeyRoutes, err)
	}
	m := make(map[string]Route, len(raw))
	for host, v := range raw {
		r, err := decode(v)
		if err != nil {
			s.log.Warn("skipping malformed route", "host", host, "err", err)
			continue
		}
		m[NormalizeHost(host)] = r
	}
	s.table.replace(m)
	s.log.Info("routes loaded", "hosts", len(m))
	return nil
}

func (s *Syncer) applyHost(ctx context.Context, host string) error {
	if host == reloadAll {
		return s.LoadAll(ctx)
	}
	if host == TLSResetMessage {
		if s.OnTLSReset != nil {
			s.OnTLSReset()
		}
		return nil
	}
	v, err := s.rdb.HGet(ctx, KeyRoutes, host).Result()
	if errors.Is(err, redis.Nil) {
		s.table.remove(host)
		return nil
	}
	if err != nil {
		return err
	}
	r, err := decode(v)
	if err != nil {
		s.log.Warn("ignoring malformed route update", "host", host, "err", err)
		return nil
	}
	s.table.set(host, r)
	return nil
}

// Run follows cfg:updates until ctx ends, reconnecting with backoff and doing a
// full reload after every (re)subscribe and every resync interval.
func (s *Syncer) Run(ctx context.Context) {
	backoff := s.minBackoff
	for ctx.Err() == nil {
		err := s.follow(ctx)
		if s.subscribed.Swap(false) {
			backoff = s.minBackoff // it was healthy until now: retry quickly
		}
		if ctx.Err() != nil {
			return
		}
		s.log.Warn("route updates interrupted; serving last known map", "err", err, "retry_in", backoff.String())
		select {
		case <-ctx.Done():
			return
		case <-time.After(backoff):
		}
		backoff = min(backoff*2, s.maxBackoff)
	}
}

func (s *Syncer) follow(ctx context.Context) error {
	sub := s.rdb.Subscribe(ctx, Channel)
	defer sub.Close()

	if _, err := sub.Receive(ctx); err != nil {
		return fmt.Errorf("subscribe: %w", err)
	}
	if err := s.LoadAll(ctx); err != nil {
		return err
	}
	s.subscribed.Store(true)
	lastFull := time.Now()

	for {
		wait := max(s.resync-time.Since(lastFull), time.Millisecond)
		msg, err := sub.ReceiveTimeout(ctx, wait)
		if err != nil {
			if ctx.Err() != nil {
				return ctx.Err()
			}
			var nerr interface{ Timeout() bool }
			if errors.As(err, &nerr) && nerr.Timeout() && time.Since(lastFull) >= s.resync {
				if err := s.LoadAll(ctx); err != nil {
					return err
				}
				lastFull = time.Now()
				continue
			}
			return err
		}
		switch m := msg.(type) {
		case *redis.Message:
			if err := s.applyHost(ctx, m.Payload); err != nil {
				return err
			}
		case *redis.Subscription:
			// Re-subscribed after a reconnect: updates may have been missed.
			if err := s.LoadAll(ctx); err != nil {
				return err
			}
			lastFull = time.Now()
		}
	}
}

func decode(v string) (Route, error) {
	var r Route
	if err := json.Unmarshal([]byte(v), &r); err != nil {
		return r, err
	}
	if r.DomainState == "" {
		r.DomainState = "active" // schema 1 had no per-domain state
	}
	return r, nil
}
