// Package usage counts proxied requests per container and flushes the counts to Redis,
// where the control plane rolls them up into billing-period usage.
package usage

import (
	"context"
	"sync"
	"time"

	"github.com/redis/go-redis/v9"
)

const (
	keyPrefix = "gw:usage:"
	keyTTL    = 7 * 24 * time.Hour
)

// Counter keeps per-hour, per-container request counts in memory. Add is cheap and safe
// for concurrent use; Flush moves the counts to Redis hashes gw:usage:<YYYYMMDDHH UTC>.
type Counter struct {
	rdb *redis.Client
	now func() time.Time

	mu      sync.Mutex
	pending map[string]map[string]int64 // hour key -> container public id -> count
}

func New(rdb *redis.Client, now func() time.Time) *Counter {
	if now == nil {
		now = time.Now
	}
	return &Counter{rdb: rdb, now: now, pending: map[string]map[string]int64{}}
}

// Add counts one request for the container, in the hour it arrived.
func (c *Counter) Add(publicID string) {
	key := keyPrefix + c.now().UTC().Format("2006010215")
	c.mu.Lock()
	bucket := c.pending[key]
	if bucket == nil {
		bucket = map[string]int64{}
		c.pending[key] = bucket
	}
	bucket[publicID]++
	c.mu.Unlock()
}

// Flush writes the pending counts in one pipeline. On error the counts are kept and
// retried by the next flush, so a Redis outage delays usage instead of losing it.
func (c *Counter) Flush(ctx context.Context) error {
	c.mu.Lock()
	batch := c.pending
	c.pending = map[string]map[string]int64{}
	c.mu.Unlock()
	if len(batch) == 0 {
		return nil
	}

	pipe := c.rdb.Pipeline()
	for key, bucket := range batch {
		for id, n := range bucket {
			pipe.HIncrBy(ctx, key, id, n)
		}
		pipe.Expire(ctx, key, keyTTL)
	}
	if _, err := pipe.Exec(ctx); err != nil {
		c.restore(batch)
		return err
	}
	return nil
}

func (c *Counter) restore(batch map[string]map[string]int64) {
	c.mu.Lock()
	defer c.mu.Unlock()
	for key, bucket := range batch {
		into := c.pending[key]
		if into == nil {
			into = map[string]int64{}
			c.pending[key] = into
		}
		for id, n := range bucket {
			into[id] += n
		}
	}
}

// Run flushes every interval until ctx ends, then flushes once more with a short
// deadline of its own (ctx is already done by then).
func (c *Counter) Run(ctx context.Context, every time.Duration, onError ...func(error)) {
	report := func(err error) {
		if err != nil && len(onError) > 0 {
			onError[0](err)
		}
	}
	t := time.NewTicker(every)
	defer t.Stop()
	for {
		select {
		case <-ctx.Done():
			final, cancel := context.WithTimeout(context.Background(), 3*time.Second)
			report(c.Flush(final))
			cancel()
			return
		case <-t.C:
			report(c.Flush(ctx))
		}
	}
}
