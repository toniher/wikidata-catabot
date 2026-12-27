<?php

require_once( __DIR__ . '/vendor/autoload.php' );

// Detect commandline args
$conffile = 'config.json';
$csvfile = 'list.csv';


if ( count( $argv ) > 1 ) {
	$conffile = $argv[1];
}

if ( count( $argv ) > 2 ) {
	$csvfile = $argv[2];
}


// Detect if files
if ( ! file_exists( $conffile ) || ! file_exists( $csvfile ) ) {
	die( "Files needed" );
}

$confjson = loadConfig( $conffile );

$wikiconfig = null;

if ( array_key_exists( "wikipedia", $confjson ) ) {
	$wikiconfig = $confjson["wikipedia"];
}

$props = $confjson;

$wpapi = createApi( $wikiconfig );

$results = readCsv( $csvfile, $props["delimiter"], $props["enclosure"] );
$string = "";

if ( array_key_exists( "header", $props ) ) {
	$string.= $props["header"];
}

$rowi = 0;

foreach ( $results as $row ) {
	
	$si = "|-\n| ";
	$ss = " || ";
	
	if ( $rowi == 0 ) {
		$si = "{| class=\"wikitable sortable\"\n! ";
	}
	if ( count( $row ) > 0 ) {
		
		if ( array_key_exists( "types", $props ) && $rowi > 0 ) {
			$row = processRow( $row, $props["types"] );
		}
		
		$string.= $si.implode( $ss, $row )."\n";
	}
	
	$rowi++;
}

$string.="|}\n";

if ( array_key_exists( "footer", $props ) ) {
	$string.= $props["footer"];

}

$contentTxt = getPageContent( $wpapi, $props["page"] );

if ( $contentTxt ) {

	$contentTxt = replaceContent( $contentTxt, $string, $props );

	// echo $contentTxt, "\n";
	putPage( $wpapi, $contentTxt, $props["page"] ); 

}

logout( $wpapi );
