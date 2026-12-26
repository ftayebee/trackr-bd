// Package events counts GA4 event names per container and flushes the counts to Redis,
// where the control plane rolls them up for the dashboard charts. Only the name is kept.
package events

import (
	"context"
	"sync"
	"time"

	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/reqlog"
)

const (
	keyPrefix = "gw:events:"
	keyTTL    = 7 * 24 * time.Hour
)

const (
	// MaxNames is the most distinct event names kept per container per hour. Names come
	// from the visitor; those past the limit are counted together as Other.
	MaxNames = 50
	Other    = "(other)"
	// purchase is always counted under its own name and takes none of the MaxNames.
	purchase = "purchase"
)

// hourCounts is container public id -> event name -> count.
type hourCounts map[string]map[string]int64

// add puts n on the container's name. The name has already passed admit.
func (h hourCounts) add(publicID, event string, n int64) {
	names := h[publicID]
	if names == nil {
		names = map[string]int64{}
		h[publicID] = names
	}
	names[event] += n
}

// Counter keeps per-hour, per-container event counts in memory. Add is cheap and safe
// for concurrent use; Flush moves the counts to Redis hashes gw:events:<YYYYMMDDHH UTC>
// with fields <public id>|<event>.
type Counter struct {
	rdb *redis.Client
	now func() time.Time

	mu      sync.Mutex
	pending map[string]hourCounts // hour key -> counts
	// The names admitted per container in the hour admittedHour. They outlive flushes,
	// so MaxNames bounds what reaches Redis; only the current hour is held.
	admittedHour string
	admitted     map[string]map[string]bool
}

func New(rdb *redis.Client, now func() time.Time) *Counter {
	if now == nil {
		now = time.Now
	}
	return &Counter{rdb: rdb, now: now, pending: map[string]hourCounts{}}
}

// Add counts one event for the container, in the hour it arrived. An empty name is not
// counted; a long one is cut as the request log cuts it.
func (c *Counter) Add(publicID, event string) {
	if event == "" {
		return
	}
	event = reqlog.CapEvent(event)
	c.mu.Lock()
	defer c.mu.Unlock()
	// Read the clock under the lock, so a late caller cannot bring back the previous hour
	// and reset the allowance.
	key := keyPrefix + c.now().UTC().Format("2006010215")
	c.hour(key).add(publicID, c.admit(key, publicID, event), 1)
}

// admit returns the name to count under: event itself while the container has room for it
// this hour, else Other. The caller holds mu.
func (c *Counter) admit(key, publicID, event string) string {
	if key != c.admittedHour {
		c.admittedHour, c.admitted = key, map[string]map[string]bool{}
	}
	names := c.admitted[publicID]
	if names == nil {
		names = map[string]bool{}
		c.admitted[publicID] = names
	}
	if event == Other || event == purchase || names[event] {
		return event
	}
	if len(names) >= MaxNames {
		return Other
	}
	names[event] = true
	return event
}

// hour returns the pending counts for an hour key. The caller holds mu.
func (c *Counter) hour(key string) hourCounts {
	h := c.pending[key]
	if h == nil {
		h = hourCounts{}
		c.pending[key] = h
	}
	return h
}

// Flush writes the pending counts in one pipeline. On error the counts are kept and
// retried by the next flush, so a Redis outage delays them instead of losing them.
func (c *Counter) Flush(ctx context.Context) error {
	c.mu.Lock()
	batch := c.pending
	c.pending = map[string]hourCounts{}
	c.mu.Unlock()
	if len(batch) == 0 {
		return nil
	}

	pipe := c.rdb.Pipeline()
	for key, containers := range batch {
		for id, names := range containers {
			for event, n := range names {
				pipe.HIncrBy(ctx, key, id+"|"+event, n)
			}
		}
		pipe.Expire(ctx, key, keyTTL)
	}
	if _, err := pipe.Exec(ctx); err != nil {
		c.restore(batch)
		return err
	}
	return nil
}

// restore merges a failed batch back. Its names were admitted when they were counted.
func (c *Counter) restore(batch map[string]hourCounts) {
	c.mu.Lock()
	defer c.mu.Unlock()
	for key, containers := range batch {
		into := c.hour(key)
		for id, names := range containers {
			for event, n := range names {
				into.add(id, event, n)
			}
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
