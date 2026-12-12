// Package tlsstore is a certmagic.Storage backed by Redis, so every gateway shares one
// set of certificates and ACME accounts. Values are encrypted with AES-256-GCM; keys
// never sit in Redis as plain bytes.
//
// Layout (prefix "gw:tls:"):
//
//	gw:tls:<certmagic key>   encrypted value (nonce || ciphertext)
//	gw:tls-meta              hash: certmagic key -> "<unix nanos> <size>" (for Stat)
//	gw:tls-lock:<name>       lock token, with a TTL refreshed while held
package tlsstore

import (
	"context"
	"crypto/aes"
	"crypto/cipher"
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	"io/fs"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/caddyserver/certmagic"
	"github.com/redis/go-redis/v9"
)

const (
	lockTTL      = 30 * time.Second
	lockPoll     = 500 * time.Millisecond
	lockRefresh  = 10 * time.Second
	scanPageSize = 500
)

var (
	unlockScript  = redis.NewScript(`if redis.call("GET", KEYS[1]) == ARGV[1] then return redis.call("DEL", KEYS[1]) end return 0`)
	refreshScript = redis.NewScript(`if redis.call("GET", KEYS[1]) == ARGV[1] then return redis.call("PEXPIRE", KEYS[1], ARGV[2]) end return 0`)
)

type heldLock struct {
	token  string
	cancel context.CancelFunc
}

// Store implements certmagic.Storage.
type Store struct {
	rdb        *redis.Client
	aead       cipher.AEAD
	prefix     string // "gw:tls:"
	metaKey    string // "gw:tls-meta"
	lockPrefix string // "gw:tls-lock:"

	mu    sync.Mutex
	locks map[string]heldLock
}

var _ certmagic.Storage = (*Store)(nil)

// New returns a Store. key must be exactly 32 bytes (AES-256).
func New(rdb *redis.Client, key []byte, prefix string) (*Store, error) {
	if len(key) != 32 {
		return nil, fmt.Errorf("tlsstore: key must be 32 bytes, got %d", len(key))
	}
	block, err := aes.NewCipher(key)
	if err != nil {
		return nil, err
	}
	aead, err := cipher.NewGCM(block)
	if err != nil {
		return nil, err
	}
	base := strings.TrimSuffix(prefix, ":")
	return &Store{
		rdb: rdb, aead: aead, prefix: prefix,
		metaKey: base + "-meta", lockPrefix: base + "-lock:",
		locks: map[string]heldLock{},
	}, nil
}

func (s *Store) Store(ctx context.Context, key string, value []byte) error {
	nonce := make([]byte, s.aead.NonceSize())
	if _, err := rand.Read(nonce); err != nil {
		return err
	}
	sealed := s.aead.Seal(nonce, nonce, value, []byte(key)) // the key is bound as additional data
	meta := strconv.FormatInt(time.Now().UnixNano(), 10) + " " + strconv.Itoa(len(value))
	_, err := s.rdb.TxPipelined(ctx, func(p redis.Pipeliner) error {
		p.Set(ctx, s.prefix+key, sealed, 0)
		p.HSet(ctx, s.metaKey, key, meta)
		return nil
	})
	return err
}

func (s *Store) Load(ctx context.Context, key string) ([]byte, error) {
	sealed, err := s.rdb.Get(ctx, s.prefix+key).Bytes()
	if errors.Is(err, redis.Nil) {
		return nil, fs.ErrNotExist
	}
	if err != nil {
		return nil, err
	}
	n := s.aead.NonceSize()
	if len(sealed) < n {
		return nil, fmt.Errorf("tlsstore: value for %q is too short", key)
	}
	plain, err := s.aead.Open(nil, sealed[:n], sealed[n:], []byte(key))
	if err != nil {
		return nil, fmt.Errorf("tlsstore: cannot decrypt %q (wrong GW_TLS_STORAGE_KEY?)", key)
	}
	return plain, nil
}

// Delete removes the key, or every key under it when it names a directory.
func (s *Store) Delete(ctx context.Context, key string) error {
	children, err := s.scan(ctx, key+"/")
	if err != nil {
		return err
	}
	keys := append(children, key)
	_, err = s.rdb.TxPipelined(ctx, func(p redis.Pipeliner) error {
		for _, k := range keys {
			p.Del(ctx, s.prefix+k)
			p.HDel(ctx, s.metaKey, k)
		}
		return nil
	})
	return err
}

func (s *Store) Exists(ctx context.Context, key string) bool {
	if n, err := s.rdb.Exists(ctx, s.prefix+key).Result(); err == nil && n > 0 {
		return true
	}
	children, err := s.scan(ctx, key+"/")
	return err == nil && len(children) > 0
}

// List returns the keys directly under path, or (recursive) every file and directory below it.
func (s *Store) List(ctx context.Context, path string, recursive bool) ([]string, error) {
	base := strings.TrimSuffix(path, "/")
	scanFrom := ""
	if base != "" {
		scanFrom = base + "/"
	}
	files, err := s.scan(ctx, scanFrom)
	if err != nil {
		return nil, err
	}
	if len(files) == 0 {
		return nil, fs.ErrNotExist
	}

	seen := map[string]bool{}
	var out []string
	add := func(k string) {
		if !seen[k] {
			seen[k] = true
			out = append(out, k)
		}
	}
	for _, f := range files {
		parts := strings.Split(strings.TrimPrefix(f, scanFrom), "/")
		if !recursive {
			add(scanFrom + parts[0])
			continue
		}
		for i := range parts {
			add(scanFrom + strings.Join(parts[:i+1], "/"))
		}
	}
	return out, nil
}

func (s *Store) Stat(ctx context.Context, key string) (certmagic.KeyInfo, error) {
	meta, err := s.rdb.HGet(ctx, s.metaKey, key).Result()
	if err == nil {
		var nanos, size int64
		if _, scanErr := fmt.Sscanf(meta, "%d %d", &nanos, &size); scanErr == nil {
			return certmagic.KeyInfo{Key: key, Modified: time.Unix(0, nanos), Size: size, IsTerminal: true}, nil
		}
	} else if !errors.Is(err, redis.Nil) {
		return certmagic.KeyInfo{}, err
	}
	if s.Exists(ctx, key) {
		return certmagic.KeyInfo{Key: key, IsTerminal: false}, nil
	}
	return certmagic.KeyInfo{}, fs.ErrNotExist
}

// Lock blocks until the named lock is held or ctx is done. The lock expires after
// lockTTL unless this process keeps refreshing it, so a crashed holder frees it.
func (s *Store) Lock(ctx context.Context, name string) error {
	token := randomToken()
	for {
		ok, err := s.rdb.SetNX(ctx, s.lockPrefix+name, token, lockTTL).Result()
		if err != nil && ctx.Err() == nil {
			return err
		}
		if ok {
			refreshCtx, cancel := context.WithCancel(context.Background())
			s.mu.Lock()
			s.locks[name] = heldLock{token: token, cancel: cancel}
			s.mu.Unlock()
			go s.keepAlive(refreshCtx, name, token)
			return nil
		}
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(lockPoll):
		}
	}
}

// Unlock releases the lock only if this Store holds it.
func (s *Store) Unlock(ctx context.Context, name string) error {
	s.mu.Lock()
	held, ok := s.locks[name]
	delete(s.locks, name)
	s.mu.Unlock()
	if !ok {
		return nil
	}
	held.cancel()
	return unlockScript.Run(ctx, s.rdb, []string{s.lockPrefix + name}, held.token).Err()
}

// DeleteAll removes every certificate, key and account under the prefix (tls-reset).
func (s *Store) DeleteAll(ctx context.Context) error {
	keys, err := s.scan(ctx, "")
	if err != nil {
		return err
	}
	_, err = s.rdb.TxPipelined(ctx, func(p redis.Pipeliner) error {
		for _, k := range keys {
			p.Del(ctx, s.prefix+k)
		}
		p.Del(ctx, s.metaKey)
		return nil
	})
	return err
}

func (s *Store) stopRefresh(name string) {
	s.mu.Lock()
	defer s.mu.Unlock()
	if held, ok := s.locks[name]; ok {
		held.cancel()
	}
}

func (s *Store) keepAlive(ctx context.Context, name, token string) {
	t := time.NewTicker(lockRefresh)
	defer t.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-t.C:
			_ = refreshScript.Run(ctx, s.rdb, []string{s.lockPrefix + name}, token, lockTTL.Milliseconds()).Err()
		}
	}
}

// scan returns certmagic keys (without the Redis prefix) that start with from.
func (s *Store) scan(ctx context.Context, from string) ([]string, error) {
	pattern := s.prefix + escapeGlob(from) + "*"
	var out []string
	var cursor uint64
	for {
		keys, next, err := s.rdb.Scan(ctx, cursor, pattern, scanPageSize).Result()
		if err != nil {
			return nil, err
		}
		for _, k := range keys {
			out = append(out, strings.TrimPrefix(k, s.prefix))
		}
		if next == 0 {
			return out, nil
		}
		cursor = next
	}
}

func escapeGlob(s string) string {
	r := strings.NewReplacer(`\`, `\\`, `*`, `\*`, `?`, `\?`, `[`, `\[`, `]`, `\]`)
	return r.Replace(s)
}

func randomToken() string {
	b := make([]byte, 16)
	_, _ = rand.Read(b)
	return hex.EncodeToString(b)
}
