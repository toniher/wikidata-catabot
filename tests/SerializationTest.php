<?php

use PHPUnit\Framework\TestCase;

/** RevisionSaver sends the whole entity back, so loading and saving must not alter it **/
final class SerializationTest extends TestCase {

	public function testRoundTripKeepsAllValueTypes(): void {
		$values = [
			[ "quantity", "quantity", [ "amount" => "+5", "unit" => "1" ] ],
			[ "monolingualtext", "monolingualtext", [ "text" => "Hola", "language" => "ca" ] ],
			[ "wikibase-item", "wikibase-entityid", [ "entity-type" => "item", "numeric-id" => 5, "id" => "Q5" ] ],
			[ "external-id", "string", "abc" ],
		];
		$claims = [];
		foreach ( $values as $i => [ $datatype, $type, $value ] ) {
			$property = "P" . ( $i + 1 );
			$claims[$property] = [ [
				"mainsnak" => [ "snaktype" => "value", "property" => $property, "datavalue" => [ "value" => $value, "type" => $type ] ],
				"type" => "statement", "id" => 'Q1$' . $i, "rank" => "normal",
			] ];
		}

		$factory = createDataModelFactory();
		$entity = $factory->newEntityDeserializer()->deserialize( [ "type" => "item", "id" => "Q1", "claims" => $claims ] );
		$out = $factory->newEntitySerializer()->serialize( $entity );

		foreach ( $claims as $property => [ $claim ] ) {
			$this->assertEquals( $claim["mainsnak"]["datavalue"], $out["claims"][$property][0]["mainsnak"]["datavalue"] );
		}
	}
}
