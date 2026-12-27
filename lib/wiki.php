<?php

use Addwiki\Mediawiki\Api\Client\Action\ActionApi;
use Addwiki\Mediawiki\Api\Client\Action\Request\ActionRequest;

/** Wikipedia page reading and writing **/

function getPageContent( ActionApi $api, string $page ): ?string {
	$outcome = $api->request( ActionRequest::simplePost( 'query', [
		"titles" => $page,
		"prop" => "revisions",
		"rvslots" => "*",
		"rvprop" => "content",
		"formatversion" => 2,
	] ) );

	return $outcome["query"]["pages"][0]["revisions"][0]["slots"]["main"]["content"] ?? null;
}

function putPage( ActionApi $api, string $contentTxt, string $page ): void {
	$api->request( ActionRequest::simplePost( 'edit', [
		"title" => $page,
		"summary" => "Actualitza Catabot",
		"text" => $contentTxt,
		"token" => $api->getToken(),
	] ) );
}
