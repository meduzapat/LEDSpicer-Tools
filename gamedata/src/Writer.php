<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * Writes the kept sets as gameData v2 lines.
 */
final class Writer {

	/// M and K attributes after n, in writing order.
	private const ATTRIBUTES = ['ps', 'cs', 'c', 'b', 'pm', 'sm'];

	/**
	 * The header, the L lines by use (most used first, then by content), then each parent M in name
	 * order followed by its clones' K lines, each K holding only what differs from its M. A clone whose
	 * parent is not kept is an M.
	 *
	 * @param array<string, Machine> $machines kept sets keyed by name (PHP makes numeric names int keys).
	 * @return string[]
	 */
	public static function lines(string $version, array $machines): array {
		$uses = [];
		foreach ($machines as $machine) {
			foreach ($machine->layouts as $layout)
				$uses[$layout] = ($uses[$layout] ?? 0) + 1;
		}
		$layouts = array_keys($uses);
		usort($layouts, fn(string $a, string $b): int => $uses[$b] <=> $uses[$a] ?: strcmp($a, $b));
		$ids   = array_combine($layouts, range(1, count($layouts)));
		$lines = ["<GD v=\"2\" mame=\"$version\"/>"];
		foreach ($ids as $layout => $id)
			$lines[] = "<L id=\"$id\">$layout</L>";

		$parents = $clones = [];
		foreach ($machines as $machine) {
			if (isset($machines[$machine->cloneof]))
				$clones[$machine->cloneof][] = $machine->name;
			else
				$parents[] = $machine->name;
		}
		sort($parents, SORT_STRING);
		foreach ($parents as $parent) {
			$attributes = self::attributes($machines[$parent], $ids);
			$lines[]    = self::element('M', $parent, $attributes);
			$list       = $clones[$parent] ?? [];
			sort($list, SORT_STRING);
			foreach ($list as $clone) {
				$own  = self::attributes($machines[$clone], $ids);
				$diff = [];
				foreach (self::ATTRIBUTES as $key) {
					if (($own[$key] ?? '0') !== ($attributes[$key] ?? '0'))
						$diff[$key] = $own[$key] ?? '0';
				}
				// A K inherits what it leaves out: an unknown play mode cannot be written, a start mode that follows
				// its play mode is written when the parent's is set.
				if (($diff['pm'] ?? '') === '0')
					throw new \LogicException("$clone: unknown play mode under $parent's {$attributes['pm']}");
				if (($diff['sm'] ?? '') === '0')
					$diff['sm'] = $machines[$clone]->startMode();
				$lines[] = self::element('K', $clone, $diff);
			}
		}
		return $lines;
	}

	/**
	 * ps, cs, c, b, pm and sm of a set; cs and b are left out when 0, pm when unknown, sm unless set.
	 *
	 * @param array<string, int> $ids L id by content.
	 * @return array<string, string>
	 */
	private static function attributes(Machine $machine, array $ids): array {
		$slots   = range(1, max(array_keys($machine->layouts)));
		$buttons = array_map(fn(int $player): int => $machine->buttons[$player] ?? 0, $slots);
		$used    = array_unique(array_map(fn(int $player): int => $machine->buttons[$player] ?? 0, array_keys($machine->layouts)));
		return array_filter([
			'ps' => (string) $machine->players,
			'cs' => (string) $machine->coins,
			'c'  => implode(',', array_map(
				fn(int $player): string => isset($machine->layouts[$player]) ? (string) $ids[$machine->layouts[$player]] : '',
				$slots
			)),
			'b'  => count($used) === 1 ? (string) reset($used) : implode(',', $buttons),
			'pm' => $machine->playMode,
			'sm' => $machine->startMode,
		], fn(string $value): bool => $value !== '0' && $value !== '');
	}

	/**
	 * @param array<string, string> $attributes
	 */
	private static function element(string $tag, string $name, array $attributes): string {
		$line = "<$tag n=\"$name\"";
		foreach ($attributes as $key => $value)
			$line .= " $key=\"$value\"";
		return "$line/>";
	}
}
