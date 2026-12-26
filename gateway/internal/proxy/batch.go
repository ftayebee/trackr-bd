package proxy

import (
	"bytes"
	"io"
	"net/url"
	"strings"
	"sync"
)

// batchCap is the most of a /g/collect body that is copied aside to read event names from.
const batchCap = 64 << 10

// maxBatchEvents is the most event names counted from one request. Real batches are small
// (a handful of lines); without a limit one crafted body could add thousands of events.
const maxBatchEvents = 100

// batchBody copies the first batchCap bytes of a request body aside as the proxy streams
// it upstream, without changing, delaying or cutting what is forwarded. gtag sends several
// events in one POST as one query-string-encoded line each. The copy holds visitor data:
// only the `en` values leave this type, and it is never stored or logged.
type batchBody struct {
	io.ReadCloser
	length int64 // the request's Content-Length, or -1

	// The transport can still be reading when the response is already done.
	mu   sync.Mutex
	kept []byte
	seen int64
	eof  bool
}

func (b *batchBody) Read(p []byte) (int, error) {
	n, err := b.ReadCloser.Read(p)
	b.mu.Lock()
	defer b.mu.Unlock()
	b.kept = append(b.kept, p[:min(n, batchCap-len(b.kept))]...)
	b.seen += int64(n)
	if err == io.EOF {
		b.eof = true
	}
	return n, err
}

// events returns the `en` of each complete line copied so far that has one, up to
// maxBatchEvents of them; names beyond that are ignored. A last line
// without a newline is complete only if the whole body was read and copied.
func (b *batchBody) events() []string {
	b.mu.Lock()
	defer b.mu.Unlock()
	whole := (b.eof || b.seen == b.length) && b.seen == int64(len(b.kept))
	var names []string
	for rest := b.kept; len(rest) > 0 && len(names) < maxBatchEvents; {
		line, after, ended := bytes.Cut(rest, []byte("\n"))
		rest = after
		if !ended && !whole {
			break
		}
		// A malformed pair elsewhere in the line does not hide a readable `en`.
		values, _ := url.ParseQuery(strings.TrimSuffix(string(line), "\r"))
		if en := values.Get("en"); en != "" {
			names = append(names, en)
		}
	}
	return names
}
