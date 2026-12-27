<?php

require_once( __DIR__ . '/vendor/autoload.php' );

use Wikibase\DataModel\Entity\ItemId;

// Detect commandline args
$conffile = 'config.json';
$list = null;
$taskname = null; // If no task given, exit
$resolve = true; // If we allow wikipedia resolving


if ( count( $argv ) > 1 ) {
	$conffile = $argv[1];
}

if ( count( $argv ) > 2 ) {
	$list = $argv[2];
}

if ( count( $argv ) > 3 ) {
	$taskname = $argv[3];
}

// Detect if files
if ( ! file_exists( $conffile ) || ! file_exists( (string) $list ) ) {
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

[ , $props ] = selectTask( $confjson, $taskname );

$api = createApi( $wikidataconfig );
$wbFactory = createWbFactory( $api );

$wpapi = [];

foreach ( $props["langs_main"] as $lang ) {
	$wpapi = initializeLogin( $wpapi, $lang, $wikidataconfig['user'], $wikidataconfig['password'] );
}

$listFile = new SplFileObject($list);

$table = [];
$article_main = [];
$wp_main = [];

foreach ( $props["langs_main"] as $lang ) {

	$article_main[$lang] = [];
	$wp_main[$lang] = array_fill_keys( $props["processes"], [] );
}

while (!$listFile->eof()) {

	$line = trim( $listFile->fgets() );

	$wdid = null;

	if ( substr( $line, 0, 1 ) === "#" ) {
		# Skip if # -> Handling errors, etc.

		continue;
	}

	if ( ! empty( $line ) ) {

		// Do we resolve WikiData from Wikipedia?
		if ( $resolve ) {
			$wdid = retrieveWikidataId( $line, $wikiconfig, $wikidataconfig );
		}

		if ( $wdid ) {

			# echo "ENTRY: ".$wdid."\n"; // Only considers id -> ACTION done via configuration

			$itemLookup = $wbFactory->newItemLookup();

			$itemId = new ItemId( $wdid );
			$item = $itemLookup->getItemForId( $itemId );
			$labels = $item->getLabels()->toTextArray();
			$descriptions = $item->getDescriptions()->toTextArray();
			$sitelinks = $item->getSiteLinkList();

			$row = [];

			array_push( $row, $wdid );

			foreach ( $props["langs_main"] as $lang ) {

				$label = "";
				$desc = "";

				if ( array_key_exists( $lang, $labels ) ) {
					$label = $labels[$lang];
				}

				array_push( $row, $label );

				if ( array_key_exists( $lang, $descriptions ) ) {
					$desc = $descriptions[$lang];
				}
				array_push( $row, $desc );

				$langwiki = $lang."wiki";
				if ( $sitelinks->hasLinkWithSiteId( $langwiki ) ) {
					$pagename = $sitelinks->getBySiteId($langwiki)->getPageName();
					$badges = $sitelinks->getBySiteId($langwiki)->getBadges();
					array_push( $row, $pagename );
					array_push( $row, implode( ", ", $badges ) );
					$article_main[$lang][$wdid] = $pagename;

				} else {
					array_push( $row, "" );
					array_push( $row, "" );
				}


			}

			foreach ( $props["langs_article"] as $lang ) {

				$langwiki = $lang."wiki";
				if ( $sitelinks->hasLinkWithSiteId( $langwiki ) ) {
					$pagename = $sitelinks->getBySiteId($langwiki)->getPageName();
					$badges = $sitelinks->getBySiteId($langwiki)->getBadges();
					array_push( $row, $pagename );
					array_push( $row, implode( ", ", $badges ) );
				} else {
					array_push( $row, "" );
					array_push( $row, "" );
				}

			}

			$table[$wdid] = $row;

			usleep( 500000 ); // Delay 0.5 seconds
		}
	}
}

#var_dump( $table );

# Process data here
foreach ( $props["langs_main"] as $lang ) {

	if ( array_key_exists( $lang, $article_main ) ) {

		$pages = array_values( $article_main[$lang] );

		foreach( $props["processes"] as $process ) {

			$store = [];
			$i = 0;
			foreach ( $pages as $page ) {

				array_push( $store, $page );

				$i++;
				if ( $i > 25 ) {
					$outcome = getProcessWp( $wpapi[$lang], $process, $store );
					sleep( 1 );
					$wp_main = addToWpProcess( $wp_main, $lang, $process, $outcome );
					// var_dump( $outcome );
					$store = [];
					$i = 0;
				}
			}

			if ( count( $store ) > 0 ) {
				$outcome = getProcessWp( $wpapi[$lang], $process, $store );
				$wp_main = addToWpProcess( $wp_main, $lang, $process, $outcome );
				// var_dump( $outcome );
			}
		}
	}
}

#var_dump( $wp_main );

# Print table
foreach ( $table as $wdid => $row ) {

	$extra = [];

	foreach ( $props["langs_main"] as $lang ) {

		foreach( $props["processes"] as $process ) {

			if ( array_key_exists( $wdid, $article_main[$lang]) ) {
				$page = $article_main[$lang][$wdid];
				if ( array_key_exists( $page, $wp_main[$lang][$process] ) ) {
					$extra = $wp_main[$lang][$process][$page];
				}
			} else {
				$extra = getProcessWp( $wpapi[$lang], $process, null );
			}

		}

		echo implode( "\t", array_merge( $row, $extra ) )."\n";

	}

}

# Logout from wikis
foreach ( $props["langs_main"] as $lang ) {
	logout( $wpapi[$lang] );
}

logout( $api );

function addToWpProcess( $container, $lang, $process, $outcome ) {
	if ( ! array_key_exists( $process, $container[$lang] ) ) {
		$container[$lang][$process] = [];
	}
	foreach ( $outcome as $key => $value ) {
		$container[$lang][$process][$key] = $value;
	}

	return $container;
}
