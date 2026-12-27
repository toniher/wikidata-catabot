<?php

require_once( __DIR__ . '/vendor/autoload.php' );

// Detect commandline args
$conffile = 'config.json';
$csvfile = 'list.csv';
$taskname = null; // If no task given, exit
$finalpage = null;

if ( count( $argv ) > 1 ) {
	$conffile = $argv[1];
}

if ( count( $argv ) > 2 ) {
	$csvfile = $argv[2];
}

if ( count( $argv ) > 3 ) {
	$taskname = $argv[3];
}

if ( count( $argv ) > 4 ) {
	$finalpage = $argv[4];
}

// Detect if files
if ( ! file_exists( $conffile ) || ! file_exists( $csvfile ) || ! $finalpage ) {
	die( "Files needed" );
}

$confjson = loadConfig( $conffile );
$wikiconfig = null;

if ( array_key_exists( "wikipedia", $confjson ) ) {
	$wikiconfig = $confjson["wikipedia"];
}

[ , $props ] = selectTask( $confjson, $taskname );

$wpapi = createApi( $wikiconfig );

$results = readCsv( $csvfile, $props["delimiter"], $props["enclosure"] );
$string = "";
$header = "";

if ( count( $results ) > 0 ) {
	$string = "{| class=\"wikitable sortable\"\n";
}

if ( array_key_exists( "header", $props ) ) {
	$header = $props["header"];
	$si = "|-\n! ";
	$ss = " !! ";

	$string.= $si.implode( $ss, $header )."\n";
}


foreach ( $results as $row ) {

	$si = "|-\n| ";
	$ss = " || ";


	if ( count( $row ) > 0 ) {

		if ( $taskname === 'importa10000' ) {
			$row = processImporta10000( $row );
		}

		$string.= $si.implode( $ss, $row )."\n";
	}

}

$string.="|}\n";

if ( $string ) {

	echo $string, "\n";
	putPage( $wpapi, $string, $finalpage );

}

logout( $wpapi );
