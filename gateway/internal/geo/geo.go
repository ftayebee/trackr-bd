// Package geo tells where an address is (for now: its country), from a local MMDB country
// database (GeoLite2-Country or DB-IP country lite). It never logs an address.
package geo

import (
	"context"
	"log/slog"
	"net/netip"
	"os"
	"strings"
	"sync/atomic"
	"time"
	"unicode"

	"github.com/oschwald/maxminddb-golang/v2"
	"golang.org/x/text/unicode/norm"
)

// CheckEvery is how often Run looks for a new version of the file in production.
const CheckEvery = 10 * time.Minute

// DB answers lookups from the last database that could be read. Lookups are safe from
// any goroutine; refresh is only called by Open and then by Run.
type DB struct {
	path   string
	log    *slog.Logger
	reader atomic.Pointer[maxminddb.Reader]

	loaded  stamp // the version of the file in reader
	failing bool  // a failure was logged and nothing has been read since
}

type stamp struct {
	modified time.Time
	size     int64
}

// Open reads the database. A file that is missing or unreadable is logged, not fatal:
// lookups find nothing until Run finds one it can read.
func Open(path string, log *slog.Logger) *DB {
	d := &DB{path: path, log: log}
	d.refresh()
	return d
}

// Run reads the file again whenever it changes, until ctx ends.
func (d *DB) Run(ctx context.Context, every time.Duration) {
	tick := time.NewTicker(every)
	defer tick.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-tick.C:
			d.refresh()
		}
	}
}

func (d *DB) refresh() {
	info, err := os.Stat(d.path)
	if err != nil {
		d.fail(err)
		return
	}
	// Taken before reading: a file still being written gets a later time and is read again.
	now := stamp{modified: info.ModTime(), size: info.Size()}
	if d.reader.Load() != nil && now == d.loaded {
		d.failing = false
		return
	}
	// Read into memory rather than mapped: overwriting a mapped file in place would change
	// (or crash) lookups that are using it.
	raw, err := os.ReadFile(d.path)
	if err != nil {
		d.fail(err)
		return
	}
	reader, err := maxminddb.OpenBytes(raw)
	if err != nil {
		d.fail(err)
		return
	}
	d.reader.Store(reader)
	d.loaded, d.failing = now, false
	d.log.Info("country database loaded", "path", d.path, "type", reader.Metadata.DatabaseType,
		"built", reader.Metadata.BuildTime().UTC().Format(time.DateOnly))
}

func (d *DB) fail(err error) {
	if d.failing {
		return
	}
	d.failing = true
	d.log.Warn("cannot read the country database", "path", d.path, "keeping_old", d.reader.Load() != nil, "err", err)
}

// Location is what the database says about an address. A field is "" when it is not known;
// every field is printable ASCII, safe to send as a header value.
type Location struct {
	Country     string // ISO 3166-1 alpha-2 code
	CountryName string // in English, accents removed; only with Country
}

// Lookup finds the location of an address. An address that is not public has none.
func (d *DB) Lookup(addr netip.Addr) Location {
	addr = addr.Unmap()
	reader := d.reader.Load()
	if reader == nil || !Public(addr) {
		return Location{}
	}
	record := reader.Lookup(addr)
	var code, name string
	if err := record.DecodePath(&code, "country", "iso_code"); err != nil {
		return Location{}
	}
	loc := Location{Country: normalize(code)}
	if loc.Country == "" {
		return Location{}
	}
	if err := record.DecodePath(&name, "country", "names", "en"); err == nil {
		loc.CountryName = plainASCII(name)
	}
	return loc
}

// sharedSpace is the carrier-grade NAT range (RFC 6598): never a visitor's address on the
// internet, though the standard library counts it as neither private nor special.
var sharedSpace = netip.MustParsePrefix("100.64.0.0/10")

// Public reports whether an address can be a visitor's on the internet: not private,
// carrier-grade NAT, loopback, link-local, multicast or unspecified.
func Public(addr netip.Addr) bool {
	addr = addr.Unmap()
	return addr.IsGlobalUnicast() && !addr.IsPrivate() && !sharedSpace.Contains(addr)
}

// plainASCII removes accents ("Côte" becomes "Cote"). It answers "" when anything but
// printable ASCII is left, so a line break in the database cannot add a header.
func plainASCII(s string) string {
	var b strings.Builder
	for _, r := range norm.NFD.String(s) {
		if unicode.Is(unicode.Mn, r) { // a combining mark
			continue
		}
		if r < 0x20 || r > 0x7E {
			return ""
		}
		b.WriteRune(r)
	}
	return b.String()
}

func normalize(code string) string {
	if len(code) != 2 {
		return ""
	}
	b := []byte(code)
	for i, c := range b {
		if c >= 'a' && c <= 'z' {
			c -= 'a' - 'A'
		}
		if c < 'A' || c > 'Z' {
			return ""
		}
		b[i] = c
	}
	if string(b) == "ZZ" { // how some databases write "unknown"
		return ""
	}
	return string(b)
}
