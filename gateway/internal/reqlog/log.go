// Package reqlog keeps a short, privacy-safe log of proxied requests per container in
// capped Redis lists (gw:log:<public id>), which the control plane serves to customers.
// It never stores the client IP, the user agent or the query string; the GA4 event name
// is the only query value kept. The log is best-effort: a full buffer or a Redis outage
// drops entries rather than slowing or failing a request.
package reqlog

import (
	"context"
	"encoding/json"
	"sync/atomic"
	"time"
	"unicode/utf8"

	"github.com/redis/go-redis/v9"
)

const (
	keyPrefix  = "gw:log:"
	keep       = 1000
	keyTTL     = 31 * 24 * time.Hour // longest plan retention (Business, 30 days) plus a day
	bufferSize = 4096
)

// Entry is one proxied request. JSON keys are short because up to 1,000 are kept per container.
type Entry struct {
	T      int64   `json:"t"` // unix milliseconds
	Method string  `json:"m"`
	Path   string  `json:"p"`
	Host   string  `json:"h"`
	Status int     `json:"s"`
	DurMs  float64 `json:"d"`
	Bytes  int64   `json:"b"`
	Event  string  `json:"e"` // GA4 `en`, or ""
}

type item struct {
	id string
	e  Entry
}

type Log struct {
	rdb     *redis.Client
	ch      chan item
	dropped atomic.Int64
}

func New(rdb *redis.Client) *Log {
	return &Log{rdb: rdb, ch: make(chan item, bufferSize)}
}

// Record queues an entry without blocking; when the buffer is full the entry is dropped.
// Longest path and GA4 event name kept, in bytes. Both come from the visitor, so they are capped before they reach
// Redis; a cut value ends with "…".
const (
	MaxPath  = 256
	MaxEvent = 64
)

// capField cuts s to at most max bytes on a UTF-8 boundary, ending with "…" when it was cut.
func capField(s string, max int) string {
	if len(s) <= max {
		return s
	}
	const ellipsis = "…"
	cut := max - len(ellipsis)
	for cut > 0 && !utf8.RuneStart(s[cut]) {
		cut--
	}
	return s[:cut] + ellipsis
}

// CapEvent is a GA4 event name as an Entry keeps it: valid UTF-8 (each bad byte becomes
// U+FFFD, as JSON encoding would make it) and at most MaxEvent bytes.
func CapEvent(name string) string {
	return capField(string([]rune(name)), MaxEvent)
}

func (l *Log) Record(publicID string, e Entry) {
	e.Path = capField(e.Path, MaxPath)
	e.Event = CapEvent(e.Event)
	select {
	case l.ch <- item{publicID, e}:
	default:
		l.dropped.Add(1)
	}
}

// Dropped is the number of entries lost to a full buffer since start.
func (l *Log) Dropped() int64 { return l.dropped.Load() }

// Flush drains what is queued now and writes it in one pipeline: per container, LPUSH
// (newest first), LTRIM to the newest 1,000 and EXPIRE. On error the batch is dropped.
func (l *Log) Flush(ctx context.Context) error {
	batch := map[string][]any{}
	order := []string{}
	for n := len(l.ch); n > 0; n-- {
		it := <-l.ch
		b, err := json.Marshal(it.e)
		if err != nil {
			continue
		}
		if _, ok := batch[it.id]; !ok {
			order = append(order, it.id)
		}
		batch[it.id] = append(batch[it.id], string(b))
	}
	if len(batch) == 0 {
		return nil
	}

	pipe := l.rdb.Pipeline()
	for _, id := range order {
		vals := batch[id]
		if len(vals) > keep {
			vals = vals[len(vals)-keep:]
		}
		key := keyPrefix + id
		pipe.LPush(ctx, key, vals...)
		pipe.LTrim(ctx, key, 0, keep-1)
		pipe.Expire(ctx, key, keyTTL)
	}
	_, err := pipe.Exec(ctx)
	return err
}

// Run flushes every interval until ctx ends, then once more with a short deadline of its own.
func (l *Log) Run(ctx context.Context, every time.Duration, onError ...func(error)) {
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
			report(l.Flush(final))
			cancel()
			return
		case <-t.C:
			report(l.Flush(ctx))
		}
	}
}
