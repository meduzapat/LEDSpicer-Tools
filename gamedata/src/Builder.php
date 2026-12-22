<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Rules;
use LEDSpicerTools\Common\ShapeMap;

/**
 * Turns a -listxml dump into gameData v2 lines and the report of excluded sets and sets to review.
 */
final class Builder {

	/// Report columns.
	public const REPORT = ['set', 'reason', 'detail'];

	/** @var string[] */
	public readonly array $lines;

	/** @var list<string[]> report rows in -listxml order. */
	public readonly array $report;

	/**
	 * A set's shape is its factory one, from its shape DIPs' defaults, with the overrides and then the machine
	 * profiles over it. Whether players taking turns share one set of controls (shared) or have their own (alt) comes
	 * from nplayers.ini, the overrides and the user, never from a cabinet DIP: what upright or cocktail does differs per
	 * game (Pac-Man, Wonder Boy in Monster Land).
	 *
	 * @param Rules $overrides config/overrides.txt: ps, cs, c, b, pm (see Machine::withOverrides()) and
	 *                         arcade=yes, which skips the catver category check.
	 * @param ?Nplayers $nplayers play mode of a set, else of its parent; the shape goes over it.
	 * @param Rules $machines the user's machine profiles: ps, cs, pm; layout and panels are only the cabinet DIP's names.
	 */
	public function __construct(ListXml $listXml, Filter $filter, Rules $overrides, ?Nplayers $nplayers, ShapeMap $shapes, Rules $machines) {
		$kept = $report = [];
		foreach ($listXml->machines() as $machine) {
			$values  = [
				...$shapes->shape($machine->dips),
				...$overrides->lookup(...$machine->ruleKeys()),
				...$machines->lookup(...$machine->ruleKeys()),
			];
			$mode    = $nplayers?->mode($machine->name) ?? $nplayers?->mode($machine->cloneof);
			if ($mode !== null)
				$values += ['pm' => $mode];
			// One player neither takes turns nor plays with others.
			if (($values['ps'] ?? '') === '1')
				unset($values['pm']);
			$arcade  = ($values['arcade'] ?? '') === 'yes';
			unset($values['arcade'], $values['layout'], $values['panels']);
			$machine = $machine->withOverrides($values);
			$reason  = $filter->reason($machine, $arcade);
			if ($reason) {
				$report[] = [$machine->name, ...$reason];
				continue;
			}
			foreach ($machine->notes as $note)
				$report[] = [$machine->name, ...explode(' ', $note, 2)];
			$kept[$machine->name] = $machine;
		}
		$this->lines  = Writer::lines($listXml->version, $kept);
		$this->report = $report;
	}
}
