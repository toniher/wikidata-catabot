<?php

use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase {

	public function testResolveValueUsesQIdsAndCache(): void {
		$cache = [ "Barcelona" => "Q1492" ];

		$this->assertSame( "Q5", resolveValue( " Q5 ", $cache, null, null ) );
		$this->assertSame( "Q1492", resolveValue( "Barcelona", $cache, null, null ) );
		// Without any wiki to query the value stays, and the miss is remembered
		$this->assertSame( "Girona", resolveValue( "Girona", $cache, null, null ) );
		$this->assertArrayHasKey( "Girona", $cache );
	}

	public function testResolveDate(): void {
		$this->assertSame( "2020-03-01", resolveDate( "01-03-2020" ) );
		$this->assertSame( "2020", resolveDate( "2020-03-01", "Y-m-d", "Y" ) );
		$this->assertSame( "unknown", resolveDate( "unknown" ) );
	}

	public function testReadCsvSkipsOffsetAndBlankLines(): void {
		$file = tempnam( sys_get_temp_dir(), "csv" );
		file_put_contents( $file, "\xEF\xBB\xBFname\tvalue\n\nQ1\t\"a b\"\nQ2\tc\n" );

		$this->assertSame( [ [ "Q1", "a b" ], [ "Q2", "c" ] ], readCsv( $file, "\t", "\"", 1 ) );
		$this->assertSame( [ "name", "value" ], readCsv( $file )[0] );
		unlink( $file );
	}

	public function testProcessRow(): void {
		$this->assertSame( [ "07", 7, "" ], processRow( [ "07", "07", "" ], [ "string", "int", "int" ] ) );
	}

	public function testReplaceContent(): void {
		$props = [ "starttag" => "<!-- a -->", "endtag" => "<!-- b -->" ];

		$this->assertSame(
			"x\n<!-- a -->\nnew\n<!-- b -->\ny",
			replaceContent( "x\n<!-- a -->\nold\n<!-- b -->\ny", "new", $props )
		);
	}

	public function testProcessImporta10000(): void {
		$row = [ "Q1", "Univers", "desc", "Univers", "Q17437796", "Universe", "", "", "", "Univers", "", "100", "2020-01-01T00:00:00Z" ];

		$this->assertSame( [
			"[[:d:Q1|Q1]]", "Univers", "desc", "[[Univers]] 🏅",
			"[[:en:Universe|en]]  [[:fr:Univers|fr]]", "100", "2020-01-01T00:00:00Z",
		], processImporta10000( $row ) );
	}
}
