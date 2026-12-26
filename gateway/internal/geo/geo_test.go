package geo

import (
	"bytes"
	"context"
	"net/netip"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"

	"github.com/maxmind/mmdbwriter/mmdbtype"

	"trackr/gateway/internal/logx"
)

const (
	usAddr = "198.51.100.7"
	caAddr = "203.0.113.9"
)

func openFixture(t *testing.T, records map[string]mmdbtype.DataType) (*DB, string, *bytes.Buffer) {
	t.Helper()
	path := filepath.Join(t.TempDir(), "country.mmdb")
	writeFixture(t, path, records)
	buf := &bytes.Buffer{}
	return Open(path, logx.New(buf)), path, buf
}

func lookup(db *DB, addr string) string { return db.Lookup(netip.MustParseAddr(addr)).Country }

func TestCountryOfUSAddress(t *testing.T) {
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	if got := lookup(db, usAddr); got != "US" {
		t.Fatalf("country = %q, want US", got)
	}
}

func TestCountryOfCanadianAddress(t *testing.T) {
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"203.0.113.0/24": country("CA"), "2001:4860::/32": country("CA")})
	for _, addr := range []string{caAddr, "::ffff:" + caAddr, "2001:4860::1"} {
		if got := lookup(db, addr); got != "CA" {
			t.Errorf("%s: country = %q, want CA", addr, got)
		}
	}
}

func TestCountryIsUpperCase(t *testing.T) {
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("us")})
	if got := lookup(db, usAddr); got != "US" {
		t.Fatalf("country = %q, want US", got)
	}
}

func TestAddressWithoutARecordIsUnknown(t *testing.T) {
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	if got := lookup(db, caAddr); got != "" {
		t.Fatalf("country = %q, want none", got)
	}
}

func TestPrivateAndInvalidAddressesAreUnknown(t *testing.T) {
	// The database answers for these ranges, so only the address check can say no.
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{
		"10.0.0.0/8": country("US"), "172.16.0.0/12": country("US"), "192.168.0.0/16": country("US"),
		"127.0.0.0/8": country("US"), "169.254.0.0/16": country("US"), "fc00::/7": country("US"),
	})
	for _, addr := range []string{"10.1.2.3", "172.18.0.1", "192.168.1.1", "127.0.0.1", "169.254.1.1", "::ffff:10.1.2.3", "fd00::1", "::1", "0.0.0.0"} {
		if got := lookup(db, addr); got != "" {
			t.Errorf("%s: country = %q, want none", addr, got)
		}
	}
	if got := db.Lookup(netip.Addr{}); got != (Location{}) {
		t.Errorf("invalid address: country = %q, want none", got)
	}
}

func TestValuesThatAreNotACountryCodeAreUnknown(t *testing.T) {
	for name, rec := range map[string]mmdbtype.DataType{
		"three letters": country("USA"),
		"one letter":    country("U"),
		"empty":         country(""),
		"digits":        country("U1"),
		"line break":    country("U\n"),
		"not ASCII":     country("É"), // two bytes, one letter
		"unknown (ZZ)":  country("ZZ"),
		"a number":      mmdbtype.Map{"country": mmdbtype.Map{"iso_code": mmdbtype.Uint32(12)}},
		"no country":    mmdbtype.Map{"continent": mmdbtype.Map{"code": mmdbtype.String("NA")}},
	} {
		db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": rec})
		if got := db.Lookup(netip.MustParseAddr(usAddr)); got != (Location{}) {
			t.Errorf("%s: location = %+v, want none", name, got)
		}
	}
}

func TestCountryNameIsPlainASCIIOrEmpty(t *testing.T) {
	for in, want := range map[string]string{
		"Canada":               "Canada",
		"Côte d'Ivoire":        "Cote d'Ivoire",
		"Co\u0302te d'Ivoire":  "Cote d'Ivoire", // already decomposed
		"São Tomé & Príncipe":  "Sao Tome & Principe",
		"":                     "",
		"বাংলাদেশ":             "",
		"Canada (কানাডা)":      "",
		"Cote d’Ivoire":        "", // a typographic apostrophe is not an accent
		"Canada\nX-Evil: 1":    "",
		"Canada\r\n":           "",
		"Cana\tda":             "",
		"Cana\x00da":           "",
		"Canada\x7f":           "",
		"Canada\u0085":         "",
		"Canada\xff not UTF-8": "",
	} {
		db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": named("CA", mmdbtype.String(in))})
		if got := db.Lookup(netip.MustParseAddr(usAddr)); got != (Location{Country: "CA", CountryName: want}) {
			t.Errorf("%q: location = %+v, want CA and %q", in, got, want)
		}
	}
}

func TestCountryWithoutAUsableNameKeepsItsCode(t *testing.T) {
	for what, rec := range map[string]mmdbtype.DataType{
		"no names":         mmdbtype.Map{"country": mmdbtype.Map{"iso_code": mmdbtype.String("CA")}},
		"name is a number": named("CA", mmdbtype.Uint32(12)),
	} {
		db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": rec})
		if got := db.Lookup(netip.MustParseAddr(usAddr)); got != (Location{Country: "CA"}) {
			t.Errorf("%s: location = %+v, want only the code CA", what, got)
		}
	}
}

func TestMissingDatabaseIsLoggedOnceAndPickedUpLater(t *testing.T) {
	path := filepath.Join(t.TempDir(), "country.mmdb")
	buf := &bytes.Buffer{}
	db := Open(path, logx.New(buf))
	if got := lookup(db, usAddr); got != "" {
		t.Fatalf("country = %q without a database", got)
	}
	db.refresh()
	db.refresh()
	if n := strings.Count(buf.String(), "country database"); n != 1 {
		t.Fatalf("logged %d times, want once: %s", n, buf)
	}

	writeFixture(t, path, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	db.refresh()
	if got := lookup(db, usAddr); got != "US" {
		t.Fatalf("country = %q after the file appeared, want US", got)
	}
}

func TestDatabaseIsReadAgainAfterItChanges(t *testing.T) {
	db, path, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	writeFixture(t, path, map[string]mmdbtype.DataType{"198.51.100.0/24": country("CA")})
	touch(t, path, time.Now().Add(time.Minute))

	ctx, cancel := context.WithCancel(context.Background())
	done := make(chan struct{})
	go func() { db.Run(ctx, 5*time.Millisecond); close(done) }()
	defer func() { cancel(); <-done }()

	deadline := time.Now().Add(5 * time.Second)
	for lookup(db, usAddr) != "CA" {
		if time.Now().After(deadline) {
			t.Fatalf("country = %q, want CA from the new file", lookup(db, usAddr))
		}
		time.Sleep(5 * time.Millisecond)
	}
}

func TestUnchangedDatabaseIsNotReadAgain(t *testing.T) {
	db, _, _ := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	before := db.reader.Load()
	db.refresh()
	if db.reader.Load() != before {
		t.Fatal("the file was read again although it did not change")
	}
}

func TestFailedReReadKeepsTheOldDataAndLogsOnce(t *testing.T) {
	db, path, buf := openFixture(t, map[string]mmdbtype.DataType{"198.51.100.0/24": country("US")})
	if err := os.WriteFile(path, []byte("half a file"), 0o644); err != nil {
		t.Fatal(err)
	}
	touch(t, path, time.Now().Add(time.Minute))
	buf.Reset()
	db.refresh()
	db.refresh()
	if err := os.Remove(path); err != nil {
		t.Fatal(err)
	}
	db.refresh()

	if got := lookup(db, usAddr); got != "US" {
		t.Fatalf("country = %q, want the old data", got)
	}
	if n := strings.Count(buf.String(), `"level":"WARN"`); n != 1 {
		t.Fatalf("logged %d warnings, want 1: %s", n, buf)
	}
}

func touch(t *testing.T, path string, at time.Time) {
	t.Helper()
	if err := os.Chtimes(path, at, at); err != nil {
		t.Fatal(err)
	}
}

func TestPublicLeavesOutCarrierGradeNAT(t *testing.T) {
	for addr, want := range map[string]bool{
		"100.64.0.1":           false,
		"100.127.255.254":      false,
		"::ffff:100.64.0.1":    false,
		"224.0.0.1":            false,
		"255.255.255.255":      false,
		"ff02::1":              false,
		"100.63.255.255":       true,
		"100.128.0.1":          true,
		"8.8.8.8":              true,
		"2001:4860:4860::8888": true,
	} {
		if got := Public(netip.MustParseAddr(addr)); got != want {
			t.Errorf("Public(%s) = %v, want %v", addr, got, want)
		}
	}
}
