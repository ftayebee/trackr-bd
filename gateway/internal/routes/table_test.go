package routes

import "testing"

func TestLookupNormalizesHost(t *testing.T) {
	tb := NewTable()
	tb.replace(map[string]Route{"abc.eu.trk.localhost": {Container: "abc", State: "running", Upstream: "127.0.0.1:1"}})

	for _, host := range []string{"abc.eu.trk.localhost", "ABC.eu.trk.localhost:8780", "abc.eu.trk.localhost.", "Abc.EU.trk.localhost.:443"} {
		if r, ok := tb.Lookup(host); !ok || r.Container != "abc" {
			t.Errorf("Lookup(%q) = %+v, %v; want container abc", host, r, ok)
		}
	}
	if _, ok := tb.Lookup("other.eu.trk.localhost"); ok {
		t.Error("unknown host should not be found")
	}
}

func TestTableNotLoadedUntilReplaced(t *testing.T) {
	tb := NewTable()
	if tb.Loaded() {
		t.Fatal("new table must not report loaded")
	}
	if _, ok := tb.Lookup("x"); ok {
		t.Fatal("empty table returned a route")
	}
	tb.replace(map[string]Route{})
	if !tb.Loaded() {
		t.Fatal("table should be loaded after replace, even when empty")
	}
}

func TestSetAndRemoveAreCopyOnWrite(t *testing.T) {
	tb := NewTable()
	tb.replace(map[string]Route{"a.x": {Container: "a"}})
	before := tb.snapshot()

	tb.set("b.x", Route{Container: "b"})
	tb.remove("a.x")

	if _, ok := before["b.x"]; ok {
		t.Error("set mutated a previously published map")
	}
	if _, ok := before["a.x"]; !ok {
		t.Error("remove mutated a previously published map")
	}
	if _, ok := tb.Lookup("a.x"); ok {
		t.Error("a.x should be gone")
	}
	if r, ok := tb.Lookup("B.X"); !ok || r.Container != "b" {
		t.Error("b.x should be present")
	}
}

func TestTLSHostsListsOnlyApprovedHostsSorted(t *testing.T) {
	tb := NewTable()
	tb.replace(map[string]Route{
		"b.example": {TLS: "allow"},
		"a.example": {TLS: "allow"},
		"c.example": {TLS: "deny"},
		"d.example": {},
	})
	got := tb.TLSHosts()
	if len(got) != 2 || got[0] != "a.example" || got[1] != "b.example" {
		t.Fatalf("TLSHosts() = %v, want [a.example b.example]", got)
	}
}
