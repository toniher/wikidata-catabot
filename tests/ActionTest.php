<?php

use DataValues\StringValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wikibase\DataModel\Entity\PropertyId;
use Wikibase\DataModel\Reference;
use Wikibase\DataModel\Snak\PropertyNoValueSnak;
use Wikibase\DataModel\Snak\PropertyValueSnak;
use Wikibase\DataModel\Statement\StatementList;

final class ActionTest extends TestCase {

	protected function setUp(): void {
		// The functions print progress messages
		ob_start();
	}

	protected function tearDown(): void {
		ob_end_clean();
	}

	private static function statement( string $value, string $type, array $qualifiers = [], array $refs = [] ): StatementList {
		$list = new StatementList();
		$list->addNewStatement(
			new PropertyValueSnak( new PropertyId( "P1" ), assignValueObject( $value, $type ) ),
			$qualifiers ?: null,
			$refs ? [ new Reference( $refs ) ] : null,
			'Q1$abc'
		);
		return $list;
	}

	private static function date( string $value ): PropertyValueSnak {
		return new PropertyValueSnak( new PropertyId( "P585" ), transformDate( $value ) );
	}

	public static function values(): array {
		return [
			[ "string", "abc", "abd" ],
			[ "number", "5", "6" ],
			[ "boolean", "true", "false" ],
			[ "time", "2020-01-02", "2020-01-03" ],
			[ "globecoordinate", "41.5,2.1", "41.5,2.2" ],
			[ "wikibase-entityid", "Q5", "Q6" ],
		];
	}

	#[DataProvider( 'values' )]
	public function testComparePropValue( string $type, string $value, string $other ): void {
		$object = assignValueObject( $value, $type );

		$this->assertTrue( comparePropValue( $object, assignValueObject( $value, $type ) ) );
		$this->assertFalse( comparePropValue( $object, assignValueObject( $other, $type ) ) );
	}

	#[DataProvider( 'values' )]
	public function testAddTwiceMakesOneStatement( string $type, string $value, string $other ): void {
		$conf = [ "prop" => "P1", "propValue" => '$1', "propValueType" => $type ];
		$list = new StatementList();

		$this->assertTrue( performActionPerId( [ "Q1", $value ], $conf, $list, "add" ) );
		$this->assertFalse( performActionPerId( [ "Q1", $value ], $conf, $list, "add" ) );
		$this->assertCount( 1, $list );
	}

	public function testDates(): void {
		$this->assertSame( 11, transformDate( "2020-01-02" )->getPrecision() );
		$this->assertSame( "+2020-05-00T00:00:00Z", transformDate( "2020-05" )->getTime() );
		$this->assertSame( "+2020-00-00T00:00:00Z", transformDate( "2020" )->getTime() );
		$other = new DataValues\TimeValue( "+2020-01-01T00:00:00Z", 0, 0, 0, 9, transformDate( "2020" )->getCalendarModel() );
		$this->assertTrue( comparePropValue( $other, transformDate( "2020" ) ) );
	}

	public function testAssignValueObject(): void {
		$this->assertSame( 2.5, assignValueObject( "2.5", "number" )->getValue() );
		$this->assertFalse( assignValueObject( "False", "boolean" )->getValue() );
		$this->assertNull( assignValueObject( "x", "number" ) );
		$this->assertNull( assignValueObject( "x", "boolean" ) );
	}

	public function testResolveRowValue(): void {
		$this->assertSame( "b", resolveRowValue( '$1', [ "a", "b" ] ) );
		$this->assertSame( '$7', resolveRowValue( '$7', [ "a" ] ) );
		$this->assertSame( "P31", resolveRowValue( "P31", [ "a" ] ) );
	}

	public function testAddDifferentQualifierOnStringMakesNewStatement(): void {
		$list = self::statement( "abc", "string", [ self::date( "2020" ) ] );
		$conf = [ "prop" => "P1", "propValue" => "abc", "propValueType" => "string", "qualifier" => "P585", "qualifierValue" => "2021" ];

		$this->assertTrue( performActionPerId( [], $conf, $list, "add" ) );
		$this->assertCount( 2, $list );
	}

	public function testAddDifferentQualifierOnItemReplacesIt(): void {
		$list = self::statement( "Q5", "wikibase-entityid", [ self::date( "2020" ) ] );
		$conf = [ "prop" => "P1", "propValue" => "Q5", "qualifier" => "P585", "qualifierValue" => "2021" ];

		$this->assertTrue( performActionPerId( [], $conf, $list, "add" ) );
		$this->assertCount( 1, $list );
		foreach ( $list as $statement ) {
			$this->assertTrue( containsSnak( $statement->getQualifiers(), self::date( "2021" ) ) );
			$this->assertCount( 1, $statement->getQualifiers() );
		}
	}

	public function testAddSecondReference(): void {
		$url = new PropertyValueSnak( new PropertyId( "P854" ), new StringValue( "http://a" ) );
		$list = self::statement( "abc", "string", [], [ $url ] );
		$conf = [ "prop" => "P1", "propValue" => "abc", "propValueType" => "string", "ref" => "P854", "refValue" => "http://b" ];

		$this->assertTrue( performActionPerId( [], $conf, $list, "add" ) );
		$this->assertFalse( performActionPerId( [], $conf, $list, "add" ) );
		foreach ( $list as $statement ) {
			$this->assertCount( 2, $statement->getReferences() );
		}
	}

	public static function deletions(): array {
		return [
			"value only" => [ [], true ],
			"same qualifier" => [ [ "qualifier" => "P585", "qualifierValue" => "2020" ], true ],
			"other qualifier" => [ [ "qualifier" => "P585", "qualifierValue" => "2021" ], false ],
			"qualifier without value" => [ [ "qualifier" => "P585", "qualifierValue" => "" ], false ],
			"unused empty qualifier" => [ [ "qualifier" => "", "qualifierValue" => "" ], true ],
			"missing reference" => [ [ "ref" => "P854", "refValue" => "http://a" ], false ],
			"other value" => [ [ "propValue" => "xyz" ], false ],
		];
	}

	#[DataProvider( 'deletions' )]
	public function testDelete( array $extra, bool $deleted ): void {
		$list = self::statement( "abc", "string", [ self::date( "2020" ) ] );
		$conf = $extra + [ "prop" => "P1", "propValue" => "abc", "propValueType" => "string" ];
		$removed = [];

		$this->assertSame( $deleted, performActionPerId( [], $conf, $list, "delete", $removed ) );
		$this->assertSame( $deleted ? [ 'Q1$abc' ] : [], $removed );
		$this->assertCount( $deleted ? 0 : 1, $list );
	}

	public function testNoValueStatementIsSkipped(): void {
		$list = new StatementList();
		$list->addNewStatement( new PropertyNoValueSnak( new PropertyId( "P1" ) ) );

		$this->assertTrue( performActionPerId( [], [ "prop" => "P1", "propValue" => "Q5" ], $list, "add" ) );
		$this->assertCount( 2, $list );
	}
}
