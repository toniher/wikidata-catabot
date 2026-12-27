<?php

use Addwiki\Mediawiki\DataModel\EditInfo;
use Addwiki\Mediawiki\DataModel\Revision;
use Addwiki\Wikibase\Api\WikibaseFactory;
use Addwiki\Wikibase\DataModel\ItemContent;
use DataValues\BooleanValue;
use DataValues\DataValue;
use DataValues\Geo\Values\GlobeCoordinateValue;
use DataValues\Geo\Values\LatLongValue;
use DataValues\NumberValue;
use DataValues\StringValue;
use DataValues\TimeValue;
use Wikibase\DataModel\Entity\EntityId;
use Wikibase\DataModel\Entity\EntityIdValue;
use Wikibase\DataModel\Entity\Item;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\PropertyId;
use Wikibase\DataModel\Reference;
use Wikibase\DataModel\Snak\PropertyValueSnak;
use Wikibase\DataModel\Snak\SnakList;
use Wikibase\DataModel\Statement\Statement;
use Wikibase\DataModel\Statement\StatementList;
use Wikibase\DataModel\Term\Fingerprint;
use Wikibase\DataModel\Term\Term;
use Wikibase\DataModel\Term\TermList;

/** Action functions **/

function createItem( WikibaseFactory $wbFactory, array $row, array $props ): ?ItemId {
	$fingerprint = addFingerprintFromRow( $row, $props );

	if ( ! $fingerprint ) {
		return null;
	}

	$edit = new Revision( new ItemContent( new Item( null, $fingerprint ) ) );
	$itemId = $wbFactory->newRevisionSaver()->save( $edit, new EditInfo( "Adding " . $row[0] ) )->getId();

	if ( $itemId ) {
		echo "Added item:\t" . $itemId . "\t" . $row[0] . "\n";
	}

	return $itemId;
}

/* Function for modifying headers. Only aliases are added; headerdelete is not implemented */
function performHeaderAction( WikibaseFactory $wbFactory, string|EntityId $id, array $row, array $props ): void {
	$lang = $props["lang"] ?? "en";
	$toalias = [];

	foreach ( $props["headeradd"] ?? [] as $add ) {
		if ( array_key_exists( "alias", $add ) ) {
			$lang = $add["lang"] ?? $lang;
			$toalias[$lang][] = resolveRowValue( $add["alias"], $row );
		}
	}

	if ( ! $toalias ) {
		return;
	}

	$revision = $wbFactory->newRevisionGetter()->getFromId( $id );
	$item = $revision->getContent()->getData();

	foreach ( $toalias as $lang => $aliases ) {
		$item->setAliases( $lang, $aliases );
	}

	$wbFactory->newRevisionSaver()->save( $revision, new EditInfo( $props["desc"] ) );
	echo "~ Modified header:\t" . $id . "\t" . $row[0] . "\n";
}

/* Function for adding and removing statements */
function performAction( WikibaseFactory $wbFactory, string|EntityId $id, array $row, array $props ): void {
	$revision = $wbFactory->newRevisionGetter()->getFromId( $id );
	$statementList = $revision->getContent()->getData()->getStatements();

	$added = false;
	$removed = [];

	foreach ( $props["add"] ?? [] as $add ) {
		$added = performActionPerId( $row, $add, $statementList, "add", $removed ) || $added;
	}
	foreach ( $props["delete"] ?? [] as $delete ) {
		performActionPerId( $row, $delete, $statementList, "delete", $removed );
	}

	$editInfo = new EditInfo( $props["desc"] );

	if ( $added ) {
		$wbFactory->newRevisionSaver()->save( $revision, $editInfo );
	}
	// Saving an entity does not drop missing statements: they have to be removed one by one
	foreach ( $removed as $guid ) {
		$wbFactory->newStatementRemover()->remove( $guid, $editInfo );
	}

	if ( $added || $removed ) {
		echo "~ Commited:\t" . $id . "\t" . $row[0] . "\n";
	}
}

/**
 * Apply one "add" or "delete" entry of a task to a statement list.
 * GUIDs of statements to be deleted are appended to $removed.
 * Returns whether the list changed.
 */
function performActionPerId( array $row, array $props, StatementList $statementList, string $type, array &$removed = [] ): bool {
	$value = static fn ( array $conf, string $key, string $default = "" ): string =>
		array_key_exists( $key, $conf ) ? (string) resolveRowValue( $conf[$key], $row ) : $default;

	$propId = $value( $props, "prop" );
	$propValue = $value( $props, "propValue" );
	$propValueType = $value( $props, "propValueType", "wikibase-entityid" ); // Default entity

	echo "@" . $propId . " :: " . $propValue . "---" . $propValueType . "\n";

	// Set when a configured qualifier or reference lacks a value in this row
	$incomplete = false;

	$qualifierSnaks = [];
	foreach ( $props["qualifiers"] ?? [ $props ] as $qualifier ) {
		$qualifierPropId = $value( $qualifier, "qualifier" );
		$qualifierValue = $value( $qualifier, "qualifierValue" );

		if ( $qualifierPropId && $qualifierValue ) {
			$qualifierSnaks[] = new PropertyValueSnak(
				new PropertyId( $qualifierPropId ),
				assignValueObject( $qualifierValue, $value( $qualifier, "qualifierValueType", "time" ) )
			);
		} elseif ( $qualifierPropId ) {
			$incomplete = true;
		}
	}

	$refSnak = null;
	$refPropId = $value( $props, "ref" );
	$refValue = $value( $props, "refValue" );

	if ( $refPropId && $refValue ) {
		$refSnak = new PropertyValueSnak(
			new PropertyId( $refPropId ),
			assignValueObject( $refValue, $value( $props, "refValueType", "string" ) )
		);
	} elseif ( $refPropId ) {
		$incomplete = true;
	}

	if ( ! $propId || $propValue === "" ) {
		return false;
	}

	$propIdObject = new PropertyId( $propId );
	$valueObject = assignValueObject( $propValue, $propValueType );

	$matches = [];
	foreach ( $statementList->getByPropertyId( $propIdObject ) as $statement ) {
		$mainSnak = $statement->getMainSnak();
		if ( $mainSnak instanceof PropertyValueSnak && comparePropValue( $mainSnak->getDataValue(), $valueObject ) ) {
			$matches[] = $statement;
		}
	}

	$hasQualifiers = static function ( Statement $statement ) use ( $qualifierSnaks ): bool {
		foreach ( $qualifierSnaks as $snak ) {
			if ( ! containsSnak( $statement->getQualifiers(), $snak ) ) {
				return false;
			}
		}
		return true;
	};
	$hasReference = static function ( Statement $statement ) use ( $refSnak ): bool {
		foreach ( $statement->getReferences() as $reference ) {
			if ( containsSnak( $reference->getSnaks(), $refSnak ) ) {
				return true;
			}
		}
		return false;
	};

	if ( $type === "delete" ) {
		$changed = false;

		foreach ( $incomplete ? [] : $matches as $statement ) {
			$guid = $statement->getGuid();

			if ( $guid && $hasQualifiers( $statement ) && ( ! $refSnak || $hasReference( $statement ) ) ) {
				$statementList->removeStatementsWithGuid( $guid );
				$removed[] = $guid;
				$changed = true;
				echo "deleted statement $propId : $propValue\n";
			}
		}

		return $changed;
	}

	$withQualifiers = array_values( array_filter( $matches, $hasQualifiers ) );

	// Item values: one statement per value, its qualifiers get replaced.
	// Other types: different qualifiers make a different statement.
	$target = $withQualifiers[0] ?? ( $valueObject instanceof EntityIdValue ? ( $matches[0] ?? null ) : null );

	if ( ! $target ) {
		$statementList->addNewStatement(
			new PropertyValueSnak( $propIdObject, $valueObject ),
			$qualifierSnaks ?: null,
			$refSnak ? [ new Reference( [ $refSnak ] ) ] : null
		);
		echo "added statement $propId : $propValue\n";
		return true;
	}

	$changed = false;

	// As before, qualifiers and references are only extended when the statement already has some
	if ( count( $target->getQualifiers() ) > 0 && ! $hasQualifiers( $target ) ) {
		$target->setQualifiers( new SnakList( $qualifierSnaks ) );
		$changed = true;
	}
	if ( $refSnak && count( $target->getReferences() ) > 0 && ! $hasReference( $target ) ) {
		$target->addNewReference( $refSnak );
		$changed = true;
	}

	return $changed;
}

/** Comparison functions **/

function containsSnak( iterable $snaks, PropertyValueSnak $wanted ): bool {
	foreach ( $snaks as $snak ) {
		if ( $snak instanceof PropertyValueSnak
			&& $snak->getPropertyId()->equals( $wanted->getPropertyId() )
			&& comparePropValue( $snak->getDataValue(), $wanted->getDataValue() )
		) {
			return true;
		}
	}
	return false;
}

function comparePropValue( DataValue $datavalue, DataValue $other ): bool {
	if ( $datavalue instanceof TimeValue && $other instanceof TimeValue ) {
		return $datavalue->getPrecision() === $other->getPrecision()
			&& $datavalue->getCalendarModel() === $other->getCalendarModel()
			&& truncateTime( $datavalue ) === truncateTime( $other );
	}

	if ( $datavalue instanceof GlobeCoordinateValue && $other instanceof GlobeCoordinateValue ) {
		return abs( $datavalue->getLatitude() - $other->getLatitude() ) < 1e-7
			&& abs( $datavalue->getLongitude() - $other->getLongitude() ) < 1e-7;
	}

	return $datavalue->equals( $other );
}

/** Drop the parts of a timestamp below its precision, e.g. 1990-01-01 and 1990-00-00 as years **/
function truncateTime( TimeValue $time ): string {
	preg_match( '/^([+-])0*(\d+)-(\d\d)-(\d\d)(.*)$/', $time->getTime(), $m );
	$precision = $time->getPrecision();

	return $m[1] . $m[2]
		. ( $precision >= TimeValue::PRECISION_MONTH ? "-" . $m[3] : "" )
		. ( $precision >= TimeValue::PRECISION_DAY ? "-" . $m[4] : "" )
		. ( $precision > TimeValue::PRECISION_DAY ? $m[5] : "" );
}

/** Assign property value **/
/** TODO: To put all cases **/

function assignValueObject( string $propValue, string $propValueType ): ?object {
	echo "** " . $propValue . " -- " . $propValueType . "\n";

	switch ( $propValueType ) {
		case "string":
			return new StringValue( $propValue );

		case "globecoordinate":
			// TODO: We assume first latitude and second longitude -> Further checking
			$latlong = explode( ",", $propValue );
			return new GlobeCoordinateValue( new LatLongValue( floatval( $latlong[0] ), floatval( $latlong[1] ) ), 1e-8 );

		case "time":
			return transformDate( $propValue );

		case "number":
			// $propValue + 0 gives an int or a float
			return is_numeric( $propValue ) ? new NumberValue( $propValue + 0 ) : null;

		case "boolean":
			$bool = [ "true" => true, "false" => false ][strtolower( $propValue )] ?? null;
			return $bool === null ? null : new BooleanValue( $bool );

		default:
			return new EntityIdValue( new ItemId( $propValue ) );
	}
}

function addFingerprintFromRow( array $row, array $props ): ?Fingerprint {
	// For now consider only label
	if ( ! $row[0] ) {
		return null;
	}

	return new Fingerprint( new TermList( [ new Term( $props["lang"] ?? "en", $row[0] ) ] ) );
}

/** Further resolve row value from row or beyond **/

function resolveRowValue( mixed $rowValue, array $row ): mixed {
	if ( is_string( $rowValue ) && preg_match( '/^\$(\d+)$/', $rowValue, $match ) ) {
		return $row[(int) $match[1]] ?? $rowValue;
	}

	return $rowValue;
}

/* Return timevalue */
function transformDate( string $datestr, string $calendar = "http://www.wikidata.org/entity/Q1985727" ): TimeValue {
	// TODO: This should handle exceptions
	$parts = count( explode( "-", $datestr ) );

	[ $input, $precision ] = match ( true ) {
		$parts > 2 => [ "+" . $datestr . "T00:00:00Z", TimeValue::PRECISION_DAY ],
		$parts === 2 => [ "+" . $datestr . "-00T00:00:00Z", TimeValue::PRECISION_MONTH ],
		default => [ "+" . $datestr . "-00-00T00:00:00Z", TimeValue::PRECISION_YEAR ],
	};

	return new TimeValue( $input, 0, 0, 0, $precision, $calendar );
}
