package main

import (
	"bytes"
	"strings"
	"testing"

	"trackr/gateway/internal/logx"
)

func TestTraefikProxyProtocolNeedsTrustedProxies(t *testing.T) {
	t.Setenv("GW_TRAEFIK_PROXY_PROTOCOL", "1")
	logs := &bytes.Buffer{}

	if opt, err := traefikOptions(true, logx.New(logs)); err != nil || !opt.ProxyProtocol || logs.Len() != 0 {
		t.Fatalf("with trusted proxies: %+v %v %s", opt, err, logs)
	}
	// Traefik would send headers the listeners cannot read, which stops all tracking.
	opt, err := traefikOptions(false, logx.New(logs))
	if err != nil || opt.ProxyProtocol || !strings.Contains(logs.String(), "GW_TRUSTED_PROXIES is empty") {
		t.Fatalf("without trusted proxies: %+v %v %s", opt, err, logs)
	}
}

func TestInvalidIngressSettingsStopTheGateway(t *testing.T) {
	for name, value := range map[string]string{
		"GW_TRUSTED_PROXIES":     "172.18.0.0/99",
		"GW_TRAEFIK_STATIC_RULE": "Host(`a.example`)",
	} {
		t.Run(name, func(t *testing.T) {
			t.Setenv(name, value)
			if err := run(logx.New(&bytes.Buffer{})); err == nil || !strings.Contains(err.Error(), name) {
				t.Fatalf("run() = %v, want an error naming %s", err, name)
			}
		})
	}
}
