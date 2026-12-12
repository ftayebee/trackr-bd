package routes

import (
	"bytes"
	"context"
	"errors"
	"log/slog"
	"sync/atomic"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/redis/go-redis/v9"
)

func newSyncer(t *testing.T, m *miniredis.Miniredis) (*Syncer, *Table) {
	t.Helper()
	rdb := redis.NewClient(&redis.Options{Addr: m.Addr(), MaxRetries: -1, DialTimeout: 200 * time.Millisecond})
	t.Cleanup(func() { _ = rdb.Close() })
	tb := NewTable()
	s := NewSyncer(rdb, tb, slog.New(slog.NewJSONHandler(&bytes.Buffer{}, nil)), time.Hour)
	s.minBackoff, s.maxBackoff = 20*time.Millisecond, 100*time.Millisecond
	return s, tb
}

func seed(m *miniredis.Miniredis, kv map[string]string) {
	m.Set(KeySchema, SchemaVersion)
	for host, v := range kv {
		m.HSet(KeyRoutes, host, v)
	}
}

func eventually(t *testing.T, within time.Duration, cond func() bool, msg string) {
	t.Helper()
	deadline := time.Now().Add(within)
	for time.Now().Before(deadline) {
		if cond() {
			return
		}
		time.Sleep(10 * time.Millisecond)
	}
	t.Fatal(msg)
}

func runSyncer(t *testing.T, s *Syncer) {
	t.Helper()
	ctx, cancel := context.WithCancel(context.Background())
	t.Cleanup(cancel)
	go s.Run(ctx)
}

func TestLoadAllReadsHash(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{
		"a.eu.trk.localhost": `{"container":"a","state":"running","limit_state":"ok","upstream":"127.0.0.1:1001","v":1}`,
		"b.eu.trk.localhost": `{"container":"b","state":"provisioning","limit_state":"ok","upstream":"","v":2}`,
	})
	s, tb := newSyncer(t, m)

	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	if !tb.Loaded() {
		t.Fatal("not loaded")
	}
	if r, ok := tb.Lookup("a.eu.trk.localhost"); !ok || r.Upstream != "127.0.0.1:1001" || r.V != 1 {
		t.Errorf("a = %+v %v", r, ok)
	}
	if r, ok := tb.Lookup("b.eu.trk.localhost"); !ok || r.State != "provisioning" {
		t.Errorf("b = %+v %v", r, ok)
	}
}

func TestLoadAllSkipsMalformedEntries(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{"good.x": `{"container":"g","state":"running"}`, "bad.x": `{not json`})
	s, tb := newSyncer(t, m)

	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	if _, ok := tb.Lookup("good.x"); !ok {
		t.Error("good entry missing")
	}
	if _, ok := tb.Lookup("bad.x"); ok {
		t.Error("malformed entry should be skipped")
	}
}

func TestSchemaThreeRejected(t *testing.T) {
	m := miniredis.RunT(t)
	m.Set(KeySchema, "3")
	s, tb := newSyncer(t, m)

	if err := s.LoadAll(context.Background()); !errors.Is(err, ErrSchemaMismatch) {
		t.Fatalf("err = %v, want ErrSchemaMismatch", err)
	}
	if tb.Loaded() {
		t.Error("table must stay unloaded on schema mismatch")
	}
}

func TestLoadAllRejectsMissingSchema(t *testing.T) {
	m := miniredis.RunT(t)
	s, _ := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); !errors.Is(err, ErrSchemaMismatch) {
		t.Fatalf("err = %v, want ErrSchemaMismatch", err)
	}
}

func TestUpdateMessageAppliesOneHost(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{"a.x": `{"container":"a","state":"provisioning"}`})
	s, tb := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	runSyncer(t, s)
	eventually(t, time.Second, func() bool { return s.subscribed.Load() }, "never subscribed")

	m.HSet(KeyRoutes, "a.x", `{"container":"a","state":"running","upstream":"127.0.0.1:2000"}`)
	m.Publish(Channel, "a.x")

	eventually(t, time.Second, func() bool {
		r, _ := tb.Lookup("a.x")
		return r.Upstream == "127.0.0.1:2000"
	}, "update not applied")
}

func TestDeleteMessageRemovesHost(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{"a.x": `{"container":"a","state":"running"}`})
	s, tb := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	runSyncer(t, s)
	eventually(t, time.Second, func() bool { return s.subscribed.Load() }, "never subscribed")

	m.HDel(KeyRoutes, "a.x")
	m.Publish(Channel, "a.x")

	eventually(t, time.Second, func() bool { _, ok := tb.Lookup("a.x"); return !ok }, "host not removed")
}

func TestStarMessageReloadsAll(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{"a.x": `{"container":"a","state":"running"}`})
	s, tb := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	runSyncer(t, s)
	eventually(t, time.Second, func() bool { return s.subscribed.Load() }, "never subscribed")

	m.Del(KeyRoutes)
	m.HSet(KeyRoutes, "b.x", `{"container":"b","state":"running"}`)
	m.Publish(Channel, "*")

	eventually(t, time.Second, func() bool {
		_, okA := tb.Lookup("a.x")
		_, okB := tb.Lookup("b.x")
		return !okA && okB
	}, "full reload not applied")
}

func TestRedisOutageKeepsLastMap(t *testing.T) {
	m := miniredis.NewMiniRedis()
	if err := m.Start(); err != nil {
		t.Fatal(err)
	}
	addr := m.Addr()
	seed(m, map[string]string{"a.x": `{"container":"a","state":"running","upstream":"127.0.0.1:1"}`})
	s, tb := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	runSyncer(t, s)
	eventually(t, time.Second, func() bool { return s.subscribed.Load() }, "never subscribed")

	m.Close()
	time.Sleep(150 * time.Millisecond)
	if r, ok := tb.Lookup("a.x"); !ok || r.Upstream != "127.0.0.1:1" {
		t.Fatalf("lost route during outage: %+v %v", r, ok)
	}

	m2 := miniredis.NewMiniRedis()
	if err := m2.StartAddr(addr); err != nil {
		t.Fatal(err)
	}
	defer m2.Close()
	seed(m2, map[string]string{"a.x": `{"container":"a","state":"running","upstream":"127.0.0.1:9"}`})

	eventually(t, 3*time.Second, func() bool {
		r, _ := tb.Lookup("a.x")
		if r.Upstream == "127.0.0.1:9" {
			return true
		}
		m2.Publish(Channel, "a.x")
		return false
	}, "did not recover after Redis came back")
}

func TestSchemaOneAndTwoAccepted(t *testing.T) {
	for _, v := range []string{"1", "2"} {
		m := miniredis.RunT(t)
		m.Set(KeySchema, v)
		m.HSet(KeyRoutes, "a.x", `{"container":"a","state":"running"}`)
		s, tb := newSyncer(t, m)
		if err := s.LoadAll(context.Background()); err != nil {
			t.Fatalf("schema %s: %v", v, err)
		}
		if !tb.Loaded() {
			t.Fatalf("schema %s: table not loaded", v)
		}
	}
}

func TestMissingFieldsDefault(t *testing.T) {
	m := miniredis.RunT(t)
	m.Set(KeySchema, "1")
	m.HSet(KeyRoutes, "a.x", `{"container":"a","state":"running"}`)
	m.HSet(KeyRoutes, "b.x", `{"container":"b","state":"running","tls":"allow","domain_state":"issuing"}`)
	s, tb := newSyncer(t, m)
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	a, _ := tb.Lookup("a.x")
	if a.TLSAllowed() || a.DomainState != "active" {
		t.Fatalf("v1 entry: TLSAllowed=%v DomainState=%q, want false and active", a.TLSAllowed(), a.DomainState)
	}
	b, _ := tb.Lookup("b.x")
	if !b.TLSAllowed() || b.DomainState != "issuing" {
		t.Fatalf("v2 entry: TLSAllowed=%v DomainState=%q", b.TLSAllowed(), b.DomainState)
	}
}

func TestTLSResetMessageCallsHook(t *testing.T) {
	m := miniredis.RunT(t)
	seed(m, map[string]string{"a.x": `{"container":"a","state":"running"}`})
	s, tb := newSyncer(t, m)
	var calls atomic.Int32
	s.OnTLSReset = func() { calls.Add(1) }
	if err := s.LoadAll(context.Background()); err != nil {
		t.Fatal(err)
	}
	runSyncer(t, s)
	eventually(t, time.Second, func() bool { return s.subscribed.Load() }, "never subscribed")

	m.Publish(Channel, "tls-reset")

	eventually(t, time.Second, func() bool { return calls.Load() == 1 }, "hook not called")
	time.Sleep(50 * time.Millisecond)
	if calls.Load() != 1 {
		t.Fatalf("hook called %d times", calls.Load())
	}
	if _, ok := tb.Lookup("a.x"); !ok || tb.Len() != 1 {
		t.Fatal("tls-reset changed the table")
	}
}
