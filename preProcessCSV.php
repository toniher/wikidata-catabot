<?php

require_once( __DIR__ . '/vendor/autoload.php' );

use League\Csv\Writer;

// Detect commandline args
$conffile = 'config.json';
$csvfile = 'list.csv';
$delimiter = "\t"; // Default separator
$enclosure = "\""; // Default delimiter
$positions = array(); // Resolve positions
$dpositions = array(); // Resolve date positions
$dschema = array(); // Resolve date positions
$dschemaout = array(); // Resolve date positions
$offset = 1;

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
$wikidataconfig = null;

if ( array_key_exists( "wikipedia", $confjson ) ) {
	$wikiconfig = $confjson["wikipedia"];
}

if ( array_key_exists( "wikidata", $confjson ) ) {
	$wikidataconfig = $confjson["wikidata"];
}

if ( array_key_exists( "delimiter", $confjson ) ) {
	$delimiter = $confjson["delimiter"];
}

if ( array_key_exists( "enclosure", $confjson ) ) {
	$enclosure = $confjson["enclosure"];
}

if ( array_key_exists( "positions", $confjson ) ) {
	$positions = $confjson["positions"];
}

if ( array_key_exists( "dpositions", $confjson ) ) {
	$dpositions = $confjson["dpositions"];
}

if ( array_key_exists( "dschema", $confjson ) ) {
	$dschema = $confjson["dschema"];
}

if ( array_key_exists( "dschemaout", $confjson ) ) {
	$dschemaout = $confjson["dschemaout"];
}

if ( array_key_exists( "offset", $confjson ) ) {
	$offset = $confjson["offset"];
}

// Cache variable to store queries
$cache = array();
$oresults = array();

// If positions to resolve...
if ( count( $positions ) > 0 ) {

	$results = readCsv( $csvfile, $delimiter, $enclosure, $offset );

	foreach ( $results as $row ) {
		
		$orow = $row;
		
		foreach ( $positions as $pos ) {
			
			// We assume pos is int
			if ( array_key_exists( $pos, $orow ) ) {
				
				$orow[$pos] = resolveValue( $orow[$pos], $cache, $wikiconfig, $wikidataconfig );
			}
		}

		foreach ( $dpositions as $dpos ) {
						
			// We assume pos is int
			if ( array_key_exists( $dpos, $orow ) ) {
				
				$schema = null;
				$schemaout = null;
				
				if ( ! empty( $dschema[ $dpos ] ) ) {
					$schema = $dschema[ $dpos ];
				}
				
				if ( ! empty( $dschemaout[ $dpos ] ) ) {
					$schemaout = $dschemaout[ $dpos ];
				}

				$orow[$dpos] = resolveDate( $orow[$dpos], $schema, $schemaout );
				
			}
		}

		
		array_push( $oresults, $orow );
	
	}
	

}

if ( count( $argv ) > 3 ) {
	
	$writer = Writer::from( $argv[3], 'w+' );
	$writer->setDelimiter( $delimiter );
	$writer->setEnclosure( $enclosure );
	$writer->insertAll( $oresults ); //using an array
}
