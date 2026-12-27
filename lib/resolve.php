<?php

/** Helping functions **/

/** Q id for a value, or the value itself if none is found. Each value is looked up once. **/
function resolveValue( string $rowValue, array &$cache, ?array $wikiconfig, ?array $wikidataconfig ): string {
	if ( preg_match( "/^Q\d+$/", trim( $rowValue ) ) ) {
		return trim( $rowValue );
	}

	if ( ! array_key_exists( $rowValue, $cache ) ) {
		$cache[$rowValue] = retrieveWikidataId( $rowValue, $wikiconfig, $wikidataconfig ) ?: $rowValue;
	}

	return trim( $cache[$rowValue] );
}

function resolveDate( string $rowValue, ?string $schema = null, ?string $schemaout = null ): string {
	$date = DateTime::createFromFormat( $schema ?: "d-m-Y", $rowValue );

	return $date ? $date->format( $schemaout ?: "Y-m-d" ) : $rowValue;
}

/** Q ids pass through, then Wikipedia page, then Wikidata search in wikidata.langs **/
function retrieveWikidataId( string $title, ?array $wikiconfig, ?array $wikidataconfig ): ?string {
	# If Q value
	if ( preg_match( "/^Q\d+/", $title ) ) {
		return $title;
	}

	$title = urlencode( $title );

	if ( $wikiconfig ) {
		sleep( 2 );

		// TODO: Adding retry -> 400 bad request
		$url = $wikiconfig["url"] . "?action=query&titles=" . $title . "&format=json&prop=pageprops&ppprop=wikibase_item&redirects=true";
		$obj = json_decode( (string) file_get_contents( $url ), true );

		foreach ( $obj["query"]["pages"] ?? [] as $struct ) {
			if ( isset( $struct["pageprops"]["wikibase_item"] ) ) {
				return $struct["pageprops"]["wikibase_item"];
			}
		}
	}

	// If not matches search in Wikidata
	$wdid = null;

	foreach ( $wikidataconfig["langs"] ?? [] as $lang ) {
		sleep( 2 );

		// TODO: Adding retry -> 400 bad request
		$url = $wikidataconfig["url"] . "?action=wbsearchentities&search=" . $title . "&format=json&language=" . $lang;
		$obj = json_decode( (string) file_get_contents( $url ), true );

		foreach ( $obj["search"] ?? [] as $searchResult ) {
			$typeMatch = $searchResult["match"]["type"] ?? null;
			$langMatch = $searchResult["match"]["language"] ?? null;

			// A later language overrides an earlier one
			if ( ( $typeMatch === "label" || $typeMatch === "alias" ) && $langMatch === $lang ) {
				$wdid = $searchResult["id"];
				break;
			}
		}
	}

	return $wdid;
}
