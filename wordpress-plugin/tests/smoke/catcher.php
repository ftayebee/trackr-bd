<?php
// Request catcher for the smoke test: logs each request as one JSON line in /tmp/catch.log.
file_put_contents(
	'/tmp/catch.log',
	json_encode(
		array(
			'method' => $_SERVER['REQUEST_METHOD'],
			'path'   => parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ),
			'body'   => json_decode( file_get_contents( 'php://input' ), true ),
		)
	) . "\n",
	FILE_APPEND
);
header( 'Content-Type: application/json' );
echo '{"ok":true}';
