<?php

require_once( __DIR__ . '/vendor/autoload.php' );

// Detect commandline args
$conffile = 'config.json';
$csvfile = 'list.csv';
$taskname = null; // If no task given, exit
$resolve = true; // If we allow wikipedia resolving
$delimiter = "\t"; // Default separator
$enclosure = "\""; // Default delimiter
$offset = 1; // Default offset

if ( count( $argv ) > 1 ) {
	$conffile = $argv[1];
}

if ( count( $argv ) > 2 ) {
	$csvfile = $argv[2];
}

if ( count( $argv ) > 3 ) {
	$taskname = $argv[3];
}

// Detect if files
if ( ! file_exists( $conffile ) || ! file_exists( $csvfile ) ) {
	die( "Files needed" );
}

$confjson = loadConfig( $conffile );

$wikiconfig = null;
$wikidataconfig = null;

if ( array_key_exists( "wikipedia", $confjson ) ) {
	$wikiconfig = $confjson["wikipedia"];
}

if ( array_key_exists( "wikidata", $confjson ) ) {
	$wikidataconfig = $confjson["wikidata"];
}

if ( array_key_exists( "resolve", $confjson ) ) {
	$resolve = $confjson["resolve"];
}

if ( array_key_exists( "delimiter", $confjson ) ) {
	$delimiter = $confjson["delimiter"];
}

if ( array_key_exists( "enclosure", $confjson ) ) {
	$enclosure = $confjson["enclosure"];
}

if ( array_key_exists( "offset", $confjson ) ) {
	$offset = $confjson["offset"];
}

[ , $props ] = selectTask( $confjson, $taskname );

$api = createApi( $wikidataconfig );
$wbFactory = createWbFactory( $api );

$results = readCsv( $csvfile, $delimiter, $enclosure, $offset );

foreach ( $results as $row ) {
	
	$wdid = null;
	
	# If smaller size, continue
	if ( count( $row ) < 1 ) {
		continue;
	}
	
	if ( substr( $row[0], 0, 1 ) === "#" ) {
		# Skip if # -> Handling errors, etc.
		
		continue;
	}
	
	echo $row[0]."\n";

	// Do we resolve WikiData from Wikipedia?
	if ( $resolve ) {
		$wdid = retrieveWikidataId( $row[0], $wikiconfig, $wikidataconfig );
	} elseif ( preg_match( "/^Q\d+$/", trim( $row[0] ) ) ) {
		$wdid = trim( $row[0] );
	}
	
	if ( $wdid ) {
		// $wdid = "Q13406268"; // Dummy, for testing purposes. Must be changed
		// Add statement and ref
		echo $wdid."\n"; // Only considers id -> ACTION done via configuration
		performAction( $wbFactory, $wdid, $row, $props );
		performHeaderAction( $wbFactory, $wdid, $row, $props );
		sleep( 5 ); // Delay 5 seconds
	} else {
		
		echo "- Missing ".$row[0]."\n";

		$wdid = createItem( $wbFactory, $row, $props );
		
		if ( $wdid ) {
			
			performAction( $wbFactory, $wdid, $row, $props );
			sleep( 5 ); // Delay 5 seconds
		
		} else {
			echo "- Could not create ".$row[0]."\n";
		}
	}
	
}

logout( $api );
