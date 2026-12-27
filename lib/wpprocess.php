<?php

use Addwiki\Mediawiki\Api\Client\Action\ActionApi;
use Addwiki\Mediawiki\Api\Client\Action\Request\ActionRequest;

/** WP Process functions **/

function initializeLogin( array $container, string $lang, string $user, string $passwd ): array {
	$container[$lang] = createApi( [
		"url" => "https://" . $lang . ".wikipedia.org/w/api.php",
		"user" => $user,
		"password" => $passwd,
	] );

	return $container;
}

function getProcessWp( ActionApi $wpapi, string $process, ?array $pages ): array {
	return match ( $process ) {
		"fullpagecount" => processFullPageCount( $wpapi, $pages ),
		default => [],
	};
}

/** Size and last edit time per title; two empty columns without pages **/
function processFullPageCount( ActionApi $wpapi, ?array $pages ): array {
	if ( ! $pages ) {
		return [ "", "" ];
	}

	$outcome = $wpapi->request( ActionRequest::simplePost( 'query', [
		"titles" => implode( "|", $pages ),
		"prop" => "revisions",
		"rvslots" => "*",
		"rvprop" => "size|timestamp",
		"formatversion" => 2,
	] ) );

	$data = [];

	foreach ( $outcome["query"]["pages"] ?? [] as $page ) {
		$title = $page["title"] ?? null;
		$revision = $page["revisions"][0] ?? null;

		if ( $title && $revision ) {
			$data[$title] = [ $revision["size"] ?? "", $revision["timestamp"] ?? "" ];
		}
	}

	return $data;
}
