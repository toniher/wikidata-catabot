<?php

require_once( __DIR__ . '/vendor/autoload.php' );

use Addwiki\Mediawiki\DataModel\EditInfo;
use DataValues\StringValue;
use Wikibase\DataModel\Entity\EntityIdValue;
use Wikibase\DataModel\Entity\ItemId;
use Wikibase\DataModel\Entity\PropertyId;
use Wikibase\DataModel\Reference;
use Wikibase\DataModel\Snak\PropertyValueSnak;
use Wikibase\DataModel\Snak\SnakList;

// Detect commandline args
$conffile = 'config.json';
$csvfile = 'list.csv';
$taskname = null; // If no task given, first key will be provided
$refadd = false; // Default no adding extra refs


if ( count( $argv ) > 1 ) {
	$conffile = $argv[1];
}

if ( count( $argv ) > 2 ) {
	$csvfile = $argv[2];
}

if ( count( $argv ) > 3 ) {
	$taskname = $argv[3];
}

// Detect if files
if ( ! file_exists( $conffile ) || ! file_exists( $csvfile ) ) {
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

if ( array_key_exists( "refadd", $confjson ) ) {
	if ( $confjson["refadd"] ) {
		$refadd = true;
	}
}

// If no task given, the first one is used
[ , $props ] = selectTask( $confjson, $taskname, true );

$api = createApi( $wikidataconfig );
$wbFactory = createWbFactory( $api );

$results = readCsv( $csvfile, "\t", "\"", 1 );

foreach ( $results as $row ) {
	
	if ( substr( $row[0], 0, 1 ) === "#" ) {
		# Skip if # -> Handling errors, etc.
		
		continue;
	}
	
	echo $row[0]."\n";
	
	// TODO: Handle redirect from wiki
	$wdid = retrieveWikidataId( $row[0], $wikiconfig, null );
	if ( $wdid ) {
		// $wdid = "Q13406268"; // Dummy, for testing purposes. Must be changed
		// Add statement and ref
		echo $wdid."\n";
		addStatement( $wbFactory, $wdid, $row, $props, $wikiconfig, $refadd );
		sleep( 5 ); // Delay 5 seconds
	} else {
		echo "- Missing ".$row[0]."\n";
	}
	
}

logout( $api );

/* Function for adding statements */
function addStatement( $wbFactory, $id, $row, $props, $wikiconfig, $refadd=false ){
	
	$saver = $wbFactory->newRevisionSaver();
	
	$revision = $wbFactory->newRevisionGetter()->getFromId( $id );
	$item = $revision->getContent()->getData();
	
	$statementList = $item->getStatements();
	
	// $statementCreator = $wbFactory->newStatementCreator();
	
	$editdesc = $props["desc"];

	// Value types should be considered here or in config somehow
	$propId = $props["entity"];
	$qualifierPropId = $props["qualifier"];
	$refPropId = $props["ref"];
	
	if ( ! $propId ) {
		// Kill it if no Prop
		exit;
	}
	
	// Enable removing wrong refs
	$wrongref = null;
	$forceref = false;
	
	if ( array_key_exists( "wrongref", $props ) ) {
		
		if ( is_array( $props["wrongref"] ) ) {
			$wrongref = $props["wrongref"];
		}
		
	}
	
	if ( array_key_exists( "forceref", $props ) ) {
		
		if ( $props["forceref"] ) {
			$forceref= true;
		}
		
	}

	
	// TODO: Handle in the future multiple columns inputs. E.g., more than one qualifier or references
	
	if ( array_key_exists( 1, $row ) ) {
		
		$entityValue = $row[1];
		$qualifierValue = null;
		$refValue = null;
		
		if ( array_key_exists( 2, $row ) ) {
			$qualifierValue = $row[2];
		}

		if ( array_key_exists( 3, $row ) ) {
			$refValue = $row[3];
		}
		
		$qualifierSnaks = null;
		$referenceSnaks = null;
		$referenceArray = null;

		if ( $qualifierValue ) {
			// Qualifier
			
			$qualifierSnaks = array(

				new PropertyValueSnak( new PropertyId( $qualifierPropId ), transformDate( $qualifierValue ) ),
			);
						
		}
		
		
		if ( $refValue ) {
			// Reference URL
			$referenceSnaks = array(
				new PropertyValueSnak( new PropertyId( $refPropId ), new StringValue( $refValue ) ),
			);
			
			$referenceArray = array( new Reference( $referenceSnaks ) );
			
		}
		
		
		$propIdObject = new PropertyId( $propId );
		$itemId = retrieveWikidataId( $entityValue, $wikiconfig, null );
		$itemIdObject = new ItemId( $itemId );
		$entityObject = new EntityIdValue( $itemIdObject );
		
		$statementListProp = $statementList->getByPropertyId(  $propIdObject );
		if( $statementListProp->isEmpty() ) {
			$mainSnak =
				new PropertyValueSnak(
					$propIdObject,
					$entityObject
				);
				
			$statementList->addNewStatement( $mainSnak, $qualifierSnaks, $referenceArray );
			$saver->save( $revision, new EditInfo( $editdesc ) );
			echo "+ ".$id." added\n";
			
		} else {
			
			$exists = false;
			$add = false;
			
			foreach ( $statementListProp as $statement ) {
				
				// Get Main Snak
				$mainSnak = $statement->getMainSnak();
				$datavalue = $mainSnak->getDataValue();
				
				if ( $datavalue->getEntityId()->getNumericId() === $itemIdObject->getNumericId() ) {
					
					$exists = true;
					
					// Already exists
										
					// Check qualifiers
					$qualifiers = $statement->getQualifiers();
					
					// If no qualifiers, add to statement
					if ( count( $qualifiers ) < 1 ) {
						$statement->setQualifiers( new SnakList( $qualifierSnaks ) );
						$add = true;
					}
										
					// Check references
					$references = $statement->getReferences();

					// If no references, add to statement
					if ( count( $references ) < 1 ) {
						$statement->addNewReference( $referenceSnaks );
						$add = true;
					} else {
						
						$refaddcount = 0;
						$refcount = 0;
						
						// otherwise, add extra reference 
						foreach ( $references as $reference ) {
							
							// Get snaks
							$snaks = $reference->getSnaks();
							
							foreach ( $snaks as $snak ) {
								
								// $propertyPrev = "P".$snak->getPropertyId()->getNumericId();
								$valuePrev = $snak->getDataValue()->getValue();
								
								if ( $refValue != $valuePrev ) {
									
									// Check if reference must be removed
									if ( $wrongref ) {
										if ( in_array( $valuePrev, $wrongref ) ) {
											$references->removeReference( $reference );
											$add = true;
											echo "- Removed ref\n";
										}
									} else {
										
										if ( $forceref ) {
											$references->removeReference( $reference );
											echo "- Removed ref\n";
											$refadd = true; // Tell to add reference now
										}
										
									}
									
									$refaddcount = $refaddcount + 1;
								} 
								
							}
							
							$refcount = $refcount + 1;
						}

						if ( $refaddcount >= $refcount && $refadd ) {
							$statement->addNewReference( $referenceSnaks );
							$add = true;
							echo "+ Ref Does not exist. Added\n";
						} else {
							echo "= Ref already exists\n";
						}
					}

					break;
					
				}
				
			}
			
			if ( ! $exists ) {
				
				// Add for this case
				$mainSnak =
				new PropertyValueSnak(
					$propIdObject,
					$entityObject
				);

				// Moved to $referenceArray

				$statementList->addNewStatement( $mainSnak, $qualifierSnaks, $referenceArray );	
				$saver->save( $revision, new EditInfo( $editdesc ) );
				echo "+ ".$id." added\n";

			} else {
			
				if ( $add ) {
					$saver->save( $revision, new EditInfo( $editdesc ) );
					echo "= ".$id." modified\n";

				}
			}
			
			echo "= ".$id." already exists\n";
		}

	
	}
}
