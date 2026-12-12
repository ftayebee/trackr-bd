package usage

import (
	"context"
	"sync"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/redis/go-redis/v9"
)

type clock struct {
	mu sync.Mutex
	t  time.Time
}

func (c *clock) now() time.Time  { c.mu.Lock(); defer c.mu.Unlock(); return c.t }
func (c *clock) set(t time.Time) { c.mu.Lock(); c.t = t; c.mu.Unlock() }

func setup(t *testing.T, at time.Time) (*Counter, *miniredis.Miniredis, *clock) {
	t.Helper()
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	t.Cleanup(func() { _ = rdb.Close() })
	c := &clock{t: at}
	return New(rdb, c.now), mr, c
}

func TestFlushWritesHourBucket(t *testing.T) {
	at := time.Date(2026, 12, 12, 14, 30, 0, 0, time.UTC)
	c, mr, _ := setup(t, at)

	c.Add("qqmc59sw")
	c.Add("qqmc59sw")
	c.Add("qqmc59sw")
	c.Add("other123")
	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}

	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "3" {
		t.Fatalf("qqmc59sw = %q, want 3", got)
	}
	if got := mr.HGet("gw:usage:2026121214", "other123"); got != "1" {
		t.Fatalf("other123 = %q, want 1", got)
	}
	if ttl := mr.TTL("gw:usage:2026121214"); ttl != 7*24*time.Hour {
		t.Fatalf("ttl = %v, want 7 days", ttl)
	}

	// A second flush with nothing new adds nothing.
	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}
	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "3" {
		t.Fatalf("after empty flush = %q, want 3", got)
	}
}

func TestFlushKeepsCountsOnRedisError(t *testing.T) {
	at := time.Date(2026, 12, 12, 14, 30, 0, 0, time.UTC)
	c, mr, _ := setup(t, at)
	c.Add("qqmc59sw")
	c.Add("qqmc59sw")

	mr.SetError("LOADING redis is down")
	if err := c.Flush(context.Background()); err == nil {
		t.Fatal("want an error while Redis fails")
	}
	mr.SetError("")
	c.Add("qqmc59sw")
	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}

	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "3" {
		t.Fatalf("got %q, want 3 (failed counts kept)", got)
	}
}

func TestHourRollover(t *testing.T) {
	c, mr, clk := setup(t, time.Date(2026, 12, 12, 14, 59, 59, 0, time.UTC))
	c.Add("qqmc59sw")
	c.Add("qqmc59sw")
	clk.set(time.Date(2026, 12, 12, 15, 0, 1, 0, time.UTC))
	c.Add("qqmc59sw")

	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}

	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "2" {
		t.Fatalf("14h = %q, want 2", got)
	}
	if got := mr.HGet("gw:usage:2026121215", "qqmc59sw"); got != "1" {
		t.Fatalf("15h = %q, want 1", got)
	}
}

func TestRunFlushesOnCancel(t *testing.T) {
	c, mr, _ := setup(t, time.Date(2026, 12, 12, 14, 0, 0, 0, time.UTC))
	ctx, cancel := context.WithCancel(context.Background())
	done := make(chan struct{})
	go func() { c.Run(ctx, time.Hour); close(done) }()

	c.Add("qqmc59sw")
	cancel()
	<-done

	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "1" {
		t.Fatalf("got %q, want 1 flushed on shutdown", got)
	}
}

func TestConcurrentAdds(t *testing.T) {
	c, mr, _ := setup(t, time.Date(2026, 12, 12, 14, 0, 0, 0, time.UTC))
	var wg sync.WaitGroup
	for i := 0; i < 50; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for j := 0; j < 100; j++ {
				c.Add("qqmc59sw")
			}
		}()
	}
	wg.Wait()
	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}
	if got := mr.HGet("gw:usage:2026121214", "qqmc59sw"); got != "5000" {
		t.Fatalf("got %q, want 5000", got)
	}
}
