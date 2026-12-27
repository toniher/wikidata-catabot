<?php

use Addwiki\Mediawiki\Api\Client\Action\ActionApi;
use Addwiki\Mediawiki\Api\Client\Action\Request\ActionRequest;
use Addwiki\Mediawiki\Api\Client\Auth\UserAndPassword;
use Addwiki\Wikibase\Api\WikibaseFactory;
use Addwiki\Wikibase\DataModel\DataModelFactory;
use League\Csv\Reader;
use League\Csv\Statement;

/** Setup shared by the command line scripts **/

// The data-values 2.x libraries required by addwiki still use the deprecated Serializable interface
error_reporting( E_ALL & ~E_DEPRECATED );
// Keep warnings out of reports written to stdout
ini_set( 'display_errors', 'stderr' );

function loadConfig( string $file ): array {
	$conf = json_decode( file_get_contents( $file ), true );
	if ( ! is_array( $conf ) ) {
		die( "Invalid JSON config: $file\n" );
	}
	// Used by file_get_contents() requests; Wikimedia rejects requests without one
	ini_set( 'user_agent', $conf["useragent"] ?? "wikidata-catabot" );
	return $conf;
}

/** Returns the task name and its settings, or stops the script **/
function selectTask( array $conf, ?string $taskname, bool $defaultFirst = false ): array {
	$tasks = $conf["tasks"] ?? [];

	if ( ! $taskname && $defaultFirst ) {
		$taskname = (string) array_key_first( $tasks );
	}
	if ( ! $taskname ) {
		die( "No task specified!\n" );
	}
	if ( ! array_key_exists( $taskname, $tasks ) ) {
		die( "Unknown task: $taskname\n" );
	}

	return [ $taskname, $tasks[$taskname] ];
}

/** Login happens on the first request **/
function createApi( array $wiki ): ActionApi {
	return new ActionApi( $wiki["url"], new UserAndPassword( $wiki["user"], $wiki["password"] ) );
}

function logout( ActionApi $api ): void {
	$api->request( ActionRequest::simplePost( 'logout', [ 'token' => $api->getToken() ] ) );
	$api->clearTokens();
}

function createDataModelFactory(): DataModelFactory {
	$dataValueClasses = [
		'unknown' => 'DataValues\UnknownValue',
		'string' => 'DataValues\StringValue',
		'boolean' => 'DataValues\BooleanValue',
		'number' => 'DataValues\NumberValue',
		'quantity' => 'DataValues\QuantityValue',
		'monolingualtext' => 'DataValues\MonolingualTextValue',
		'time' => 'DataValues\TimeValue',
		'globecoordinate' => 'DataValues\Geo\Values\GlobeCoordinateValue',
		'wikibase-entityid' => 'Wikibase\DataModel\Entity\EntityIdValue',
	];

	return new DataModelFactory(
		new DataValues\Deserializers\DataValueDeserializer( $dataValueClasses ),
		new DataValues\Serializers\DataValueSerializer()
	);
}

function createWbFactory( ActionApi $api ): WikibaseFactory {
	return new WikibaseFactory( $api, createDataModelFactory() );
}

/** Rows of a CSV file, skipping the first $offset ones and blank lines **/
function readCsv( string $file, string $delimiter = "\t", string $enclosure = "\"", int $offset = 0 ): array {
	$reader = Reader::from( $file, 'r' );
	$reader->setDelimiter( $delimiter );
	$reader->setEnclosure( $enclosure );

	$records = ( new Statement() )->offset( $offset )->process( $reader )->getRecords();

	return iterator_to_array( $records, false );
}
