<?php

declare(strict_types=1);

namespace LEDSpicerTools\Tests;

/**
 * A -listxml machine with an unrelated DIP and one shape DIP of each kind.
 */
final class ShapeMachine {

	public static function element(): \DOMElement {
		$document = new \DOMDocument();
		$document->loadXML(<<<'XML'
			<machine name="game">
				<dipswitch name="Lives" tag="DSW1" mask="3"><dipvalue name="3" value="3" default="yes"/><dipvalue name="5" value="2"/></dipswitch>
				<dipswitch name="Coin Slots" tag="DSW1" mask="4"><dipvalue name="1" value="4"/><dipvalue name="2" value="0" default="yes"/></dipswitch>
				<dipswitch name="Players" tag="DSW2" mask="1"><dipvalue name="2" value="1" default="yes"/><dipvalue name="4" value="0"/></dipswitch>
				<configuration name="Cabinet" tag="IN1" mask="128"><confsetting name="Upright" value="128" default="yes"/><confsetting name="Cocktail" value="0"/></configuration>
			</machine>
			XML);
		return $document->documentElement;
	}
}
