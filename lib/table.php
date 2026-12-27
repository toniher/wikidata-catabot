<?php

/** Wikitable formatting **/

function processRow( array $row, array $types ): array {
	foreach ( $row as $c => $el ) {
		if ( ( $types[$c] ?? null ) === "int" && $el !== "" ) {
			$row[$c] = intval( $el );
		}
	}
	return $row;
}

/** Replace what is between the start and end tags of a page **/
function replaceContent( string $contentTxt, string $string, array $props ): string {
	$out = false;
	$post = false;
	$preArr = [];
	$postArr = [];

	foreach ( explode( "\n", $contentTxt ) as $line ) {
		if ( str_contains( $line, $props["starttag"] ) ) {
			$out = true;
		}
		if ( ! $out ) {
			if ( $post ) {
				$postArr[] = $line;
			} else {
				$preArr[] = $line;
			}
		}
		if ( str_contains( $line, $props["endtag"] ) ) {
			$out = false;
			$post = true;
		}
	}

	return implode( "\n", $preArr ) . "\n" . $props["starttag"] . "\n" . $string . "\n" . $props["endtag"] . "\n" . implode( "\n", $postArr );
}

/** Row of a processList.php report for the Els 10.000 contest **/
function processImporta10000( array $row ): array {
	$wd = formatWiki( $row[0], "d" );
	$lang = $row[1];
	$desc = $row[2];
	$article = formatWiki( $row[3] );
	$badge = detectBadge( $row[4] );

	$part_en = trim( formatWiki( $row[5], "en", "en" ) . detectBadge( $row[6] ) );
	$part_es = trim( formatWiki( $row[7], "es", "es" ) . detectBadge( $row[8] ) );
	$part_fr = trim( formatWiki( $row[9], "fr", "fr" ) . detectBadge( $row[10] ) );

	$interwiki = trim( implode( " ", [ $part_en, $part_es, $part_fr ] ) );

	$size = $row[11];
	$timestamp = $row[12];

	return [ $wd, $lang, $desc, $article . $badge, $interwiki, $size, $timestamp ];
}

function formatWiki( ?string $val, ?string $prefix = null, ?string $text = null ): string {
	if ( ! $val ) {
		return "";
	}

	$link = $prefix ? ":" . $prefix . ":" . $val : $val;
	$show = $text ?: $val;

	if ( $show === $val && ! $prefix ) {
		return "[[" . $show . "]]";
	}

	return "[[$link|$show]]";
}

function detectBadge( ?string $val ): string {
	return empty( $val ) ? "" : " 🏅";
}
