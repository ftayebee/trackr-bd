package ask

import (
	"net/http"
	"net/http/httptest"
	"testing"

	"trackr/gateway/internal/routes"
)

type fakeTable map[string]routes.Route

func (f fakeTable) Lookup(host string) (routes.Route, bool) {
	r, ok := f[routes.NormalizeHost(host)]
	return r, ok
}

func TestAsk(t *testing.T) {
	h := Handler(fakeTable{
		"track.shop.example": {Container: "a", TLS: "allow"},
		"pending.example":    {Container: "b", TLS: "deny"},
		"old.example":        {Container: "c"}, // schema 1: no TLS field
	})

	cases := []struct {
		name   string
		method string
		target string
		want   int
	}{
		{"approved host", http.MethodGet, "/?domain=track.shop.example", http.StatusOK},
		{"case and trailing dot", http.MethodGet, "/?domain=TRACK.shop.example.", http.StatusOK},
		{"denied host", http.MethodGet, "/?domain=pending.example", http.StatusNotFound},
		{"route without tls", http.MethodGet, "/?domain=old.example", http.StatusNotFound},
		{"unknown host", http.MethodGet, "/?domain=evil.example", http.StatusNotFound},
		{"missing domain", http.MethodGet, "/", http.StatusBadRequest},
		{"wrong method", http.MethodPost, "/?domain=track.shop.example", http.StatusMethodNotAllowed},
	}
	for _, c := range cases {
		t.Run(c.name, func(t *testing.T) {
			rec := httptest.NewRecorder()
			h.ServeHTTP(rec, httptest.NewRequest(c.method, c.target, nil))
			if rec.Code != c.want {
				t.Fatalf("%s %s = %d, want %d", c.method, c.target, rec.Code, c.want)
			}
		})
	}
}
