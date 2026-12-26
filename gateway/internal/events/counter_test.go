package events

import (
	"context"
	"fmt"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/redis/go-redis/v9"

	"trackr/gateway/internal/reqlog"
)

const hourKey = "gw:events:2026121214"

var noon = time.Date(2026, 12, 12, 14, 30, 0, 0, time.UTC)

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

func flush(t *testing.T, c *Counter) {
	t.Helper()
	if err := c.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}
}

func want(t *testing.T, mr *miniredis.Miniredis, key, field, value string) {
	t.Helper()
	if got := mr.HGet(key, field); got != value {
		t.Fatalf("%s %s = %q, want %q", key, field, got, value)
	}
}

func TestAddCountsPerContainerEventAndHour(t *testing.T) {
	c, mr, clk := setup(t, noon)

	c.Add("qqmc59sw", "page_view")
	c.Add("qqmc59sw", "page_view")
	c.Add("qqmc59sw", "purchase")
	c.Add("other123", "page_view")
	clk.set(noon.Add(time.Hour))
	c.Add("qqmc59sw", "page_view")
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|page_view", "2")
	want(t, mr, hourKey, "qqmc59sw|purchase", "1")
	want(t, mr, hourKey, "other123|page_view", "1")
	want(t, mr, "gw:events:2026121215", "qqmc59sw|page_view", "1")
	if ttl := mr.TTL(hourKey); ttl != 7*24*time.Hour {
		t.Fatalf("ttl = %v, want 7 days", ttl)
	}

	// A second flush with nothing new adds nothing.
	flush(t, c)
	want(t, mr, hourKey, "qqmc59sw|page_view", "2")
}

func TestEmptyEventIsNotCounted(t *testing.T) {
	c, mr, _ := setup(t, noon)

	c.Add("qqmc59sw", "")
	flush(t, c)

	if keys := mr.Keys(); len(keys) != 0 {
		t.Fatalf("keys = %v, want none", keys)
	}
}

func TestNamesBeyondMaxCountAsOther(t *testing.T) {
	c, mr, _ := setup(t, noon)

	for i := 0; i < MaxNames; i++ {
		c.Add("qqmc59sw", fmt.Sprintf("event_%d", i))
	}
	c.Add("qqmc59sw", "one_too_many")
	c.Add("qqmc59sw", "two_too_many")
	c.Add("qqmc59sw", "event_0") // a name already kept still counts under itself
	c.Add("other123", "one_too_many")
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|(other)", "2")
	want(t, mr, hourKey, "qqmc59sw|event_0", "2")
	want(t, mr, hourKey, "qqmc59sw|one_too_many", "")
	want(t, mr, hourKey, "other123|one_too_many", "1")
	fields, err := mr.HKeys(hourKey)
	if err != nil {
		t.Fatal(err)
	}
	if len(fields) != MaxNames+2 { // 50 names and (other), plus the second container's one
		t.Fatalf("%d fields, want %d", len(fields), MaxNames+2)
	}
}

func TestLongEventNameIsCappedLikeTheRequestLog(t *testing.T) {
	c, mr, _ := setup(t, noon)
	long := strings.Repeat("a", 500)

	c.Add("qqmc59sw", long)
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|"+reqlog.CapEvent(long), "1")
}

func TestEventNameWithPipeKeepsContainerID(t *testing.T) {
	c, mr, _ := setup(t, noon)

	c.Add("qqmc59sw", "a|b")
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|a|b", "1")
}

func TestFlushKeepsCountsWhenRedisFails(t *testing.T) {
	c, mr, _ := setup(t, noon)
	working := c.rdb
	closed := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	_ = closed.Close()
	c.rdb = closed

	c.Add("qqmc59sw", "purchase")
	c.Add("qqmc59sw", "purchase")
	if err := c.Flush(context.Background()); err == nil {
		t.Fatal("want an error while Redis fails")
	}
	c.Add("qqmc59sw", "purchase")
	c.rdb = working
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|purchase", "3")
}

// A Redis outage must not let restored batches pile up names past the limit.
func TestFailedFlushesStayWithinMaxNames(t *testing.T) {
	c, mr, _ := setup(t, noon)

	mr.SetError("LOADING redis is down")
	for round := 0; round < 3; round++ {
		for i := 0; i < MaxNames; i++ {
			c.Add("qqmc59sw", fmt.Sprintf("event_%d_%d", round, i))
		}
		if err := c.Flush(context.Background()); err == nil {
			t.Fatal("want an error while Redis fails")
		}
	}
	mr.SetError("")
	flush(t, c)

	fields, err := mr.HKeys(hourKey)
	if err != nil {
		t.Fatal(err)
	}
	if len(fields) != MaxNames+1 {
		t.Fatalf("%d fields, want %d", len(fields), MaxNames+1)
	}
	want(t, mr, hourKey, "qqmc59sw|(other)", "100") // no count is lost
}

func TestRunFlushesOnCancel(t *testing.T) {
	c, mr, _ := setup(t, noon)
	ctx, cancel := context.WithCancel(context.Background())
	done := make(chan struct{})
	go func() { c.Run(ctx, time.Hour); close(done) }()

	c.Add("qqmc59sw", "purchase")
	cancel()
	<-done

	want(t, mr, hourKey, "qqmc59sw|purchase", "1")
}

func TestConcurrentAdds(t *testing.T) {
	c, mr, _ := setup(t, noon)
	var wg sync.WaitGroup
	for i := 0; i < 50; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for j := 0; j < 100; j++ {
				c.Add("qqmc59sw", "page_view")
			}
		}()
	}
	wg.Wait()
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|page_view", "5000")
}

// A flush empties the pending batch but not the hour's allowance: Redis stays bounded.
func TestMaxNamesHoldsAcrossFlushes(t *testing.T) {
	c, mr, clk := setup(t, noon)

	for i := 0; i < MaxNames; i++ {
		c.Add("qqmc59sw", fmt.Sprintf("event_%d", i))
	}
	flush(t, c)
	clk.set(noon.Add(20 * time.Minute)) // same hour
	c.Add("qqmc59sw", "latecomer")
	c.Add("qqmc59sw", "event_0")
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|(other)", "1")
	want(t, mr, hourKey, "qqmc59sw|latecomer", "")
	want(t, mr, hourKey, "qqmc59sw|event_0", "2")
	fields, err := mr.HKeys(hourKey)
	if err != nil {
		t.Fatal(err)
	}
	if len(fields) != MaxNames+1 {
		t.Fatalf("%d fields, want %d", len(fields), MaxNames+1)
	}
}

func TestNewHourStartsWithFreshAllowance(t *testing.T) {
	c, mr, clk := setup(t, noon)

	for i := 0; i < MaxNames; i++ {
		c.Add("qqmc59sw", fmt.Sprintf("event_%d", i))
	}
	flush(t, c)
	clk.set(noon.Add(time.Hour))
	c.Add("qqmc59sw", "latecomer")
	flush(t, c)

	want(t, mr, "gw:events:2026121215", "qqmc59sw|latecomer", "1")
	want(t, mr, "gw:events:2026121215", "qqmc59sw|(other)", "")
	if len(c.admitted) != 1 || len(c.admitted["qqmc59sw"]) != 1 {
		t.Fatalf("admitted = %v, want only the current hour's name", c.admitted)
	}
}

// Purchases feed their own chart, so junk names must not be able to push them out.
func TestPurchaseIsAlwaysAdmitted(t *testing.T) {
	c, mr, _ := setup(t, noon)

	for i := 0; i < MaxNames; i++ {
		c.Add("qqmc59sw", fmt.Sprintf("event_%d", i))
	}
	c.Add("qqmc59sw", "purchase")
	c.Add("other123", "purchase")
	for i := 0; i < MaxNames; i++ { // purchase took none of the 50 slots
		c.Add("other123", fmt.Sprintf("event_%d", i))
	}
	flush(t, c)

	want(t, mr, hourKey, "qqmc59sw|purchase", "1")
	want(t, mr, hourKey, "qqmc59sw|(other)", "")
	want(t, mr, hourKey, "other123|(other)", "")
}
