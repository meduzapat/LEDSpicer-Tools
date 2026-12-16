<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

use LEDSpicerTools\Common\Rules;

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
	 * @param Rules $overrides config/overrides.txt: ps, cs, c, b, pm, sm (see Machine::withOverrides()) and
	 *                         arcade=yes, which skips the catver category check.
	 * @param ?Nplayers $nplayers play mode of a set, else of its parent; overrides go over it.
	 */
	public function __construct(ListXml $listXml, Filter $filter, Rules $overrides, ?Nplayers $nplayers) {
		$kept = $report = [];
		foreach ($listXml->machines() as $machine) {
			$values  = $overrides->lookup(...$machine->ruleKeys());
			$mode    = $nplayers?->mode($machine->name) ?? $nplayers?->mode($machine->cloneof);
			if ($mode !== null)
				$values += ['pm' => $mode];
			$arcade  = ($values['arcade'] ?? '') === 'yes';
			unset($values['arcade']);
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
