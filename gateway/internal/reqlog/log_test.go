package reqlog

import (
	"context"
	"encoding/json"
	"sort"
	"strings"
	"testing"
	"time"
	"unicode/utf8"

	"github.com/alicebob/miniredis/v2"
	"github.com/redis/go-redis/v9"
)

func setup(t *testing.T) (*Log, *miniredis.Miniredis, *redis.Client) {
	t.Helper()
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	t.Cleanup(func() { _ = rdb.Close() })
	return New(rdb), mr, rdb
}

func TestFlushPushesNewestFirstAndTrims(t *testing.T) {
	l, mr, rdb := setup(t)
	for i := 0; i < 1005; i++ {
		l.Record("abc12345", Entry{T: int64(i), Method: "GET", Path: "/g/collect", Status: 200})
	}
	l.Record("other123", Entry{T: 1, Path: "/x"})
	if err := l.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}

	ctx := context.Background()
	if n := rdb.LLen(ctx, "gw:log:abc12345").Val(); n != 1000 {
		t.Fatalf("LLEN = %d, want 1000", n)
	}
	var head Entry
	if err := json.Unmarshal([]byte(rdb.LIndex(ctx, "gw:log:abc12345", 0).Val()), &head); err != nil {
		t.Fatal(err)
	}
	if head.T != 1004 {
		t.Fatalf("head T = %d, want the last recorded (1004)", head.T)
	}
	var tail Entry
	_ = json.Unmarshal([]byte(rdb.LIndex(ctx, "gw:log:abc12345", -1).Val()), &tail)
	if tail.T != 5 {
		t.Fatalf("tail T = %d, want 5 (oldest kept)", tail.T)
	}
	if ttl := mr.TTL("gw:log:abc12345"); ttl != 31*24*time.Hour {
		t.Fatalf("TTL = %v, want 31 days (Business keeps 30)", ttl)
	}
	if n := rdb.LLen(ctx, "gw:log:other123").Val(); n != 1 {
		t.Fatalf("other container LLEN = %d, want 1", n)
	}
	if err := l.Flush(ctx); err != nil {
		t.Fatalf("empty flush: %v", err)
	}
}

func TestRecordNeverBlocks(t *testing.T) {
	l, _, rdb := setup(t)
	done := make(chan struct{})
	go func() {
		for i := 0; i < bufferSize+10; i++ {
			l.Record("abc12345", Entry{T: int64(i)})
		}
		close(done)
	}()
	select {
	case <-done:
	case <-time.After(2 * time.Second):
		t.Fatal("Record blocked with a full buffer")
	}
	if d := l.Dropped(); d != 10 {
		t.Fatalf("Dropped = %d, want 10", d)
	}
	if err := l.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}
	if n := rdb.LLen(context.Background(), "gw:log:abc12345").Val(); n != 1000 {
		t.Fatalf("LLEN = %d, want 1000", n)
	}
}

func TestFlushErrorKeepsNothingAndDoesNotPanic(t *testing.T) {
	l, mr, _ := setup(t)
	l.Record("abc12345", Entry{T: 1})
	mr.Close()

	if err := l.Flush(context.Background()); err == nil {
		t.Fatal("Flush with Redis down returned nil")
	}
	if n := len(l.ch); n != 0 {
		t.Fatalf("%d entries kept after a failed flush, want 0 (the log is best-effort)", n)
	}
}

func TestEntryJSONHasNoIPOrQuery(t *testing.T) {
	b, err := json.Marshal(Entry{T: 1, Method: "GET", Path: "/g/collect", Host: "data.shop.com", Status: 200, DurMs: 1.5, Bytes: 10, Event: "page_view"})
	if err != nil {
		t.Fatal(err)
	}
	var m map[string]any
	_ = json.Unmarshal(b, &m)
	keys := make([]string, 0, len(m))
	for k := range m {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	if got := strings.Join(keys, ","); got != "b,d,e,h,m,p,s,t" {
		t.Fatalf("keys = %s, want b,d,e,h,m,p,s,t", got)
	}
}

// A visitor controls the path and the GA4 event name: neither may bloat Redis or the Requests panel.
func TestRecordCapsVisitorControlledFields(t *testing.T) {
	l, _, rdb := setup(t)
	l.Record("abc12345", Entry{T: 1, Method: "GET", Path: "/" + strings.Repeat("p", 5000), Event: strings.Repeat("e", 5000), Host: "h"})
	l.Record("abc12345", Entry{T: 2, Method: "GET", Path: "/ok", Event: "page_view"})
	if err := l.Flush(context.Background()); err != nil {
		t.Fatal(err)
	}

	raw := rdb.LRange(context.Background(), "gw:log:abc12345", 0, -1).Val()
	var long, short Entry
	_ = json.Unmarshal([]byte(raw[1]), &long)
	_ = json.Unmarshal([]byte(raw[0]), &short)
	if len(long.Path) > MaxPath || len(long.Event) > MaxEvent {
		t.Fatalf("not capped: path %d, event %d", len(long.Path), len(long.Event))
	}
	if !strings.HasSuffix(long.Path, "…") {
		t.Fatalf("a cut path should say so: %q", long.Path[len(long.Path)-8:])
	}
	if short.Path != "/ok" || short.Event != "page_view" {
		t.Fatalf("short values changed: %+v", short)
	}
}

// The event counter stores CapEvent's result, so it must match what an entry holds once
// encoded: at most MaxEvent bytes of valid UTF-8, and stable when applied twice.
func TestCapEvent(t *testing.T) {
	if got := CapEvent("page_view"); got != "page_view" {
		t.Fatalf("short name changed: %q", got)
	}
	for _, in := range []string{strings.Repeat("é", 100), strings.Repeat("\xff", 100), "a\xffb"} {
		got := CapEvent(in)
		if len(got) > MaxEvent || !utf8.ValidString(got) || CapEvent(got) != got {
			t.Fatalf("CapEvent(%q) = %q (%d bytes)", in, got, len(got))
		}
	}
}
