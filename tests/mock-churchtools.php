<?php
/** Nachgebaute ChurchTools-Schnittstelle nur für Tests. Start: php -S localhost:9100 mock-churchtools.php
 *  Feldnamen nach der Prüfung vom 24.12.2026, alle Inhalte erfunden. */
header( 'Content-Type: application/json' );
$zustand = @file_get_contents( sys_get_temp_dir() . '/ekg-mock-zustand' ) ?: '';
$pfad    = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( 'aus' === $zustand ) { http_response_code( 503 ); exit( '{}' ); }
if ( 'Login testtoken' !== ( $_SERVER['HTTP_AUTHORIZATION'] ?? '' ) ) { http_response_code( 401 ); exit( '{"message":"Unauthorized"}' ); }
if ( 'GET' !== $_SERVER['REQUEST_METHOD'] ) { file_put_contents( sys_get_temp_dir() . '/ekg-mock-schreibversuch', $pfad ); http_response_code( 405 ); exit; }
$e = static fn( $id, $name, $von, $bis, $note = '', $dienste = array(), $kal = '2', $ab = false ) => array( 'id' => $id, 'guid' => "g$id", 'name' => $name, 'note' => $note, 'description' => $note, 'startDate' => $von, 'endDate' => $bis, 'isCanceled' => $ab, 'calendar' => array( 'domainIdentifier' => $kal, 'title' => 'x' ), 'eventServices' => $dienste );
$p = static fn( $name, $agreed = true, $sid = 1 ) => array( 'id' => 1, 'serviceId' => $sid, 'name' => $name, 'agreed' => $agreed, 'personId' => null );
$ereignisse = array(
	$e( 101, 'Christvesper', '2026-12-24T17:00:00Z', '2026-12-24T18:00:00Z', 'Lk 2, 1-20 / INTERN: Schlüssel bei Frau X', array( $p( 'Erika Beispiel' ), $p( 'Olaf Orgel', true, 24 ) ) ),
	$e( 102, 'Gottesdienst', '2026-12-27T09:00:00Z', '2026-12-27T10:00:00Z', "Predigttext: 1. Joh 1,1-4\nABENDMAHL", array( $p( 'Max Muster' ) ) ),
	$e( 103, 'Ökumenischer Gottesdienst', '2027-01-10T09:00:00Z', '2027-01-10T10:00:00Z', 'TAUFEN: 2', array( $p( 'Noch Offen', false ) ) ),
	$e( 104, 'Aufwind-Gottesdienst', '2027-07-04T08:00:00Z', '2027-07-04T09:30:00Z', '', array( $p( 'Erika Beispiel' ), $p( 'Carla Kaffee', true, 40 ), $p( null, false, 41 ), $p( 'KEINE Ferien', false, 42 ), $p( 'Olga Orgelspiel', true, 30 ), $p( null, false, 31 ), $p( 'Mia Musikus', true, 32 ), $p( 'Kurt Chorleiter', true, 34 ), $p( null, false, 35 ) ) ),
	$e( 105, 'Gottesdienst', '2027-01-17T09:00:00Z', '2027-01-17T10:00:00Z' ),
	$e( 900, 'Interne Sitzung', '2027-01-12T18:00:00Z', '2027-01-12T20:00:00Z', '', array(), '24' ),
);
if ( 'geaendert' === $zustand ) {
	$ereignisse[1] = $e( 102, 'Gottesdienst mit Chor', '2026-12-27T10:00:00Z', '2026-12-27T11:00:00Z', "Joh 3, 16\nABENDMAHL", array( $p( 'Neue Predigerin' ) ) );
	unset( $ereignisse[4] );
}
if ( 'leer' === $zustand ) { $ereignisse = array(); }
$b = static fn( $id, $von, $bis, $status = 2 ) => array( 'base' => array( 'id' => $id, 'caption' => 'GEHEIM Titel', 'statusId' => $status, 'resource' => array( 'id' => 7, 'name' => 'Gemeindesaal' ) ), 'calculated' => array( 'startDate' => $von, 'endDate' => $bis ) );
$antwort = match ( $pfad ) {
	'/api/whoami'             => array( 'id' => 5, 'firstName' => 'api' ),
	'/api/permissions/global' => array( 'churchcal' => array( 'view' => true, 'edit category' => array() ), 'churchresource' => array( 'view' => true, 'view resource' => array( 7, 8 ), 'create bookings' => 'rechte' === $zustand ? array( 7, 8 ) : array() ) ),
	'/api/resources'          => array( array( 'id' => 7, 'name' => 'Gemeindesaal' ), array( 'id' => 8, 'name' => 'Christuskirche' ), array( 'id' => 9, 'name' => 'Beamer-Raum' ), array( 'id' => 10, 'name' => 'Beamer ausleihen', 'resourceTypeId' => 2 ), array( 'id' => 11, 'name' => 'Clubraum', 'resourceTypeId' => 1 ) ),
	'/api/resourcetypes'      => 'ohne-arten' === $zustand ? false : array( array( 'id' => 1, 'name' => 'Raum' ), array( 'id' => 2, 'name' => 'Gerät' ) ),
	'/api/bookings'           => array( $b( 501, '2027-01-20T18:00:00Z', '2027-01-20T20:00:00Z' ), $b( 502, '2027-01-27T18:00:00Z', '2027-01-27T20:00:00Z', 3 ), $b( 503, '2027-02-03T18:30:00Z', '2027-02-03T19:00:00Z', 1 ) ),
	'/api/calendars'          => array( array( 'id' => 2, 'name' => 'Gottesdienst' ), array( 'id' => 24, 'name' => 'Raumbuchung' ), array( 'id' => 3, 'name' => 'Chor & <b>Musik</b>' ) ),
	'/api/services'           => 'ohne-dienste' === $zustand ? array() : array( array( 'id' => 1, 'name' => 'Predigt', 'serviceGroupId' => 1 ), array( 'id' => 24, 'name' => 'Liturgie', 'serviceGroupId' => 1 ), array( 'id' => 30, 'name' => 'Orgel', 'serviceGroupId' => 3 ), array( 'id' => 31, 'name' => 'Musikalische Leitung', 'serviceGroupId' => 3 ), array( 'id' => 32, 'name' => 'Musiker 1', 'serviceGroupId' => 3 ), array( 'id' => 34, 'name' => 'Kirchenchor', 'serviceGroupId' => 3 ), array( 'id' => 35, 'name' => 'Violine', 'serviceGroupId' => 3 ), array( 'id' => 40, 'name' => 'Kirchencafé 1', 'serviceGroupId' => 4 ), array( 'id' => 41, 'name' => 'Kirchencafé 2', 'serviceGroupId' => 4 ), array( 'id' => 42, 'name' => 'Kinderkirche', 'serviceGroupId' => 4 ) ),
	'/api/servicegroups'      => array( array( 'id' => 1, 'name' => 'Programm' ), array( 'id' => 3, 'name' => 'Musik' ), array( 'id' => 4, 'name' => 'Organisation' ) ),
	'/api/events'             => null,
	default                   => false,
};
if ( false === $antwort ) { http_response_code( 404 ); exit( '{}' ); }
if ( null === $antwort ) {   // zwei Seiten, um das Blättern zu prüfen
	$seiten = array_chunk( array_values( $ereignisse ), 4 );
	$n      = (int) ( $_GET['page'] ?? 1 );
	exit( json_encode( array( 'data' => $seiten[ $n - 1 ] ?? array(), 'meta' => array( 'pagination' => array( 'current' => $n, 'lastPage' => max( 1, count( $seiten ) ) ) ) ) ) );
}
echo json_encode( array( 'data' => $antwort ) );
