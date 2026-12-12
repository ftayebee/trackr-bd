package tlsstore

import (
	"bytes"
	"context"
	"errors"
	"io/fs"
	"sort"
	"testing"
	"time"

	"github.com/alicebob/miniredis/v2"
	"github.com/caddyserver/certmagic"
	"github.com/redis/go-redis/v9"
)

var _ certmagic.Storage = (*Store)(nil)

func key(b byte) []byte { return bytes.Repeat([]byte{b}, 32) }

func newStore(t *testing.T) (*Store, *miniredis.Miniredis, *redis.Client) {
	t.Helper()
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	s, err := New(rdb, key(1), "gw:tls:")
	if err != nil {
		t.Fatal(err)
	}
	return s, mr, rdb
}

func TestStoreLoadRoundTripIsEncrypted(t *testing.T) {
	s, mr, _ := newStore(t)
	ctx := context.Background()
	if err := s.Store(ctx, "certificates/x/x.key", []byte("PRIVATE")); err != nil {
		t.Fatal(err)
	}
	got, err := s.Load(ctx, "certificates/x/x.key")
	if err != nil || string(got) != "PRIVATE" {
		t.Fatalf("Load = %q, %v", got, err)
	}
	raw, _ := mr.Get("gw:tls:certificates/x/x.key")
	if raw == "" || bytes.Contains([]byte(raw), []byte("PRIVATE")) {
		t.Fatalf("raw value is not encrypted: %q", raw)
	}
}

func TestLoadMissingIsErrNotExist(t *testing.T) {
	s, _, _ := newStore(t)
	_, err := s.Load(context.Background(), "nope")
	if !errors.Is(err, fs.ErrNotExist) {
		t.Fatalf("err = %v, want fs.ErrNotExist", err)
	}
	if s.Exists(context.Background(), "nope") {
		t.Fatal("Exists(nope) = true")
	}
	if _, err := s.Stat(context.Background(), "nope"); !errors.Is(err, fs.ErrNotExist) {
		t.Fatalf("Stat err = %v", err)
	}
}

func TestWrongKeyCannotDecrypt(t *testing.T) {
	s, _, rdb := newStore(t)
	ctx := context.Background()
	_ = s.Store(ctx, "a", []byte("secret"))
	other, _ := New(rdb, key(2), "gw:tls:")
	if _, err := other.Load(ctx, "a"); err == nil {
		t.Fatal("Load with the wrong key succeeded")
	}
}

func TestListRecursiveAndNot(t *testing.T) {
	s, _, _ := newStore(t)
	ctx := context.Background()
	_ = s.Store(ctx, "a/b/c", []byte("1"))
	_ = s.Store(ctx, "a/d", []byte("2"))
	_ = s.Store(ctx, "ab", []byte("3")) // a sibling with a shared prefix is not under a/

	flat, err := s.List(ctx, "a", false)
	if err != nil {
		t.Fatal(err)
	}
	deep, _ := s.List(ctx, "a", true)
	sort.Strings(flat)
	sort.Strings(deep)
	if want := []string{"a/b", "a/d"}; !equal(flat, want) {
		t.Fatalf("List(a,false) = %v, want %v", flat, want)
	}
	if want := []string{"a/b", "a/b/c", "a/d"}; !equal(deep, want) {
		t.Fatalf("List(a,true) = %v, want %v", deep, want)
	}
	if _, err := s.List(ctx, "zzz", true); !errors.Is(err, fs.ErrNotExist) {
		t.Fatalf("List(empty) err = %v, want fs.ErrNotExist", err)
	}
}

func TestStatReportsSizeAndIsTerminal(t *testing.T) {
	s, _, _ := newStore(t)
	ctx := context.Background()
	_ = s.Store(ctx, "dir/file", []byte("12345"))

	file, err := s.Stat(ctx, "dir/file")
	if err != nil || file.Size != 5 || !file.IsTerminal || file.Modified.IsZero() || file.Key != "dir/file" {
		t.Fatalf("Stat(file) = %+v, %v", file, err)
	}
	dir, err := s.Stat(ctx, "dir")
	if err != nil || dir.IsTerminal {
		t.Fatalf("Stat(dir) = %+v, %v", dir, err)
	}
}

func TestDeleteRemovesKeyAndDirectory(t *testing.T) {
	s, _, _ := newStore(t)
	ctx := context.Background()
	_ = s.Store(ctx, "d/one", []byte("1"))
	_ = s.Store(ctx, "d/two", []byte("2"))
	_ = s.Store(ctx, "keep", []byte("3"))

	if err := s.Delete(ctx, "d"); err != nil {
		t.Fatal(err)
	}
	if s.Exists(ctx, "d/one") || s.Exists(ctx, "d/two") || !s.Exists(ctx, "keep") {
		t.Fatal("Delete(dir) removed the wrong keys")
	}
}

func TestLockExcludesSecondHolderUntilUnlock(t *testing.T) {
	s, _, _ := newStore(t)
	ctx := context.Background()
	if err := s.Lock(ctx, "issue_cert_x"); err != nil {
		t.Fatal(err)
	}

	short, cancel := context.WithTimeout(ctx, 700*time.Millisecond)
	defer cancel()
	if err := s.Lock(short, "issue_cert_x"); err == nil {
		t.Fatal("second Lock succeeded while held")
	}

	done := make(chan error, 1)
	go func() { done <- s.Lock(ctx, "issue_cert_x") }()
	time.Sleep(100 * time.Millisecond)
	if err := s.Unlock(ctx, "issue_cert_x"); err != nil {
		t.Fatal(err)
	}
	select {
	case err := <-done:
		if err != nil {
			t.Fatal(err)
		}
	case <-time.After(time.Second):
		t.Fatal("Lock did not succeed within 1s of Unlock")
	}
	_ = s.Unlock(ctx, "issue_cert_x")
}

func TestLockExpiresIfHolderDies(t *testing.T) {
	s, mr, rdb := newStore(t)
	ctx := context.Background()
	if err := s.Lock(ctx, "x"); err != nil {
		t.Fatal(err)
	}
	s.stopRefresh("x") // simulate the holder dying: no more refreshes
	mr.FastForward(31 * time.Second)

	other, _ := New(rdb, key(1), "gw:tls:")
	short, cancel := context.WithTimeout(ctx, time.Second)
	defer cancel()
	if err := other.Lock(short, "x"); err != nil {
		t.Fatalf("Lock after expiry: %v", err)
	}
}

func TestUnlockDoesNotReleaseSomeoneElsesLock(t *testing.T) {
	s, _, rdb := newStore(t)
	ctx := context.Background()
	other, _ := New(rdb, key(1), "gw:tls:")
	if err := other.Lock(ctx, "x"); err != nil {
		t.Fatal(err)
	}
	_ = s.Unlock(ctx, "x") // s never held it
	short, cancel := context.WithTimeout(ctx, 600*time.Millisecond)
	defer cancel()
	if err := s.Lock(short, "x"); err == nil {
		t.Fatal("foreign Unlock released the lock")
	}
}

func TestDeleteAllRemovesOnlyPrefix(t *testing.T) {
	s, mr, _ := newStore(t)
	ctx := context.Background()
	_ = s.Store(ctx, "certificates/a/a.crt", []byte("1"))
	_ = s.Store(ctx, "acme/account.json", []byte("2"))
	mr.HSet("gw:routes", "h", "{}")

	if err := s.DeleteAll(ctx); err != nil {
		t.Fatal(err)
	}
	for _, k := range mr.Keys() {
		if len(k) >= 7 && k[:7] == "gw:tls:" {
			t.Fatalf("key %s survived DeleteAll", k)
		}
	}
	if !mr.Exists("gw:routes") {
		t.Fatal("DeleteAll removed gw:routes")
	}
}

func TestNewRejectsShortKey(t *testing.T) {
	mr := miniredis.RunT(t)
	rdb := redis.NewClient(&redis.Options{Addr: mr.Addr()})
	if _, err := New(rdb, []byte("short"), "gw:tls:"); err == nil {
		t.Fatal("New accepted a 5-byte key")
	}
}

func equal(a, b []string) bool {
	if len(a) != len(b) {
		return false
	}
	for i := range a {
		if a[i] != b[i] {
			return false
		}
	}
	return true
}
