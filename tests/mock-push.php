<?php
/** Nachgebauter Push-Dienst für tests/push.php und tests/push.js: PHP_CLI_SERVER_WORKERS=8 php -S localhost:9200 tests/mock-push.php. Pfad /410/… antwortet mit 410, /503/… beim ersten Mal mit 503. */
$pfad = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ); $ablage = sys_get_temp_dir() . '/ekg-push.jsonl';
$vorher = is_file( $ablage ) ? substr_count( file_get_contents( $ablage ), json_encode( $pfad ) ) : 0;
file_put_contents( $ablage, json_encode( array( 'pfad' => $pfad, 'kopf' => array_change_key_case( getallheaders() ), 'inhalt' => base64_encode( file_get_contents( 'php://input' ) ) ) ) . "\n", FILE_APPEND | LOCK_EX );
http_response_code( str_starts_with( $pfad, '/410/' ) ? 410 : ( str_starts_with( $pfad, '/503/' ) && ! $vorher ? 503 : 201 ) );
