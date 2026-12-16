<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * One system from `mame -listxml`, with its players' controls already in gameData v2 form.
 */
final class Machine {

	/// listxml control types that exclude a set.
	public const EXCLUDED_CONTROLS = ['keypad', 'mahjong', 'hanafuda', 'gambling'];

	/// listxml control types that are not written: LEDSpicer has nothing to light for them, and on PC-based
	/// arcade boards the keyboard is the board's own, not the players'.
	public const IGNORED_CONTROLS = ['keyboard'];

	/// Control types written as they are.
	public const TYPES = ['mouse', 'lightgun', 'trackball', 'dial', 'paddle', 'pedal', 'positional', 'only_buttons'];

	/// The joystick family, written as one `joy` per stick; a stick is an analog joystick.
	public const JOYSTICKS = ['joy', 'doublejoy', 'triplejoy', 'stick'];

	/// Play modes (pm): together, taking turns on own controls, taking turns on player 1's.
	public const PLAY_MODES = ['sim', 'alt', 'shared'];

	/// Start modes (sm): STARTn starts player n, STARTn starts an n-player game, no start button.
	public const START_MODES = ['player', 'count', 'none'];

	public function __construct(
		public readonly string $name,
		public readonly string $sourcefile,
		public readonly string $cloneof,
		public readonly bool $isBios,
		public readonly bool $isDevice,
		public readonly bool $isMechanical,
		public readonly bool $isRunnable,
		public readonly int $players,
		public readonly int $coins,
		/** @var string[] listxml control types */
		public readonly array $types,
		/** @var array<int, string> L content per player number */
		public readonly array $layouts,
		/** @var array<int, int> buttons per player number */
		public readonly array $buttons,
		/** @var string[] review notes as "reason detail" */
		public readonly array $notes,
		/// One of PLAY_MODES, empty when unknown.
		public readonly string $playMode = '',
		/// One of START_MODES when set by an override, else empty: it follows the play mode, see startMode().
		public readonly string $startMode = '',
	) {}

	/**
	 * The start mode in effect: the override's, else count for turn-taking play, else player.
	 */
	public function startMode(): string {
		return $this->startMode ?: (in_array($this->playMode, ['alt', 'shared'], true) ? 'count' : 'player');
	}

	/**
	 * Keys config rules use for this machine, least specific first, see Rules::lookup().
	 *
	 * @return string[]
	 */
	public function ruleKeys(): array {
		return [$this->sourcefile, $this->cloneof, $this->name, "=$this->name"];
	}

	/**
	 * The first player without controls before a player with them, or null. MAME leaves such a player
	 * empty only in broken drivers; fewer players with controls than players is alternating play.
	 */
	public function gap(): ?int {
		$players = array_keys($this->layouts);
		sort($players);
		foreach ($players as $index => $player) {
			if ($player !== $index + 1)
				return $index + 1;
		}
		return null;
	}

	/**
	 * Builds a machine from a `<machine>` element of -listxml.
	 */
	public static function fromXml(\DOMElement $node): self {
		$input = $node->getElementsByTagName('input')->item(0);
		$types = $controls = $counts = [];
		foreach ($input?->getElementsByTagName('control') ?? [] as $control) {
			$player  = (int) ($control->getAttribute('player') ?: 1);
			$types[] = $control->getAttribute('type');
			if (in_array($control->getAttribute('type'), self::IGNORED_CONTROLS, true))
				continue;
			$controls[$player][] = [
				$control->getAttribute('type'),
				array_values(array_filter([
					$control->getAttribute('ways'), $control->getAttribute('ways2'), $control->getAttribute('ways3')
				], 'strlen')),
			];
			if ($control->hasAttribute('buttons'))
				$counts[$player][] = (int) $control->getAttribute('buttons');
		}
		[$layouts, $notes] = self::layouts($controls);
		$buttons = [];
		foreach ($counts as $player => $values) {
			$buttons[$player] = max($values);
			if (count(array_unique($values)) > 1)
				$notes[] = "buttons_differ P$player:" . implode(',', $values);
		}
		return new self(
			$node->getAttribute('name'),
			$node->getAttribute('sourcefile'),
			$node->getAttribute('cloneof'),
			$node->getAttribute('isbios') === 'yes',
			$node->getAttribute('isdevice') === 'yes',
			$node->getAttribute('ismechanical') === 'yes',
			$node->getAttribute('runnable') !== 'no',
			(int) $input?->getAttribute('players'),
			(int) $input?->getAttribute('coins'),
			array_values(array_unique($types)),
			$layouts,
			$buttons,
			array_values(array_unique($notes)),
		);
	}

	/**
	 * This machine with reviewed values over the listxml ones: ps, cs, b, pm, sm as in gameData v2, and c as
	 * per-player control lists, players comma separated, controls "+" separated, each "type[:ways...]",
	 * e.g. c=joy:8,joy:8+dial.
	 *
	 * @param array<string, string> $values
	 */
	public function withOverrides(array $values): self {
		if ($unknown = array_diff(array_keys($values), ['ps', 'cs', 'c', 'b', 'pm', 'sm']))
			throw new \UnexpectedValueException("$this->name: unknown override " . implode(', ', $unknown));
		if (isset($values['pm']) && !in_array($values['pm'], self::PLAY_MODES, true)
			|| isset($values['sm']) && !in_array($values['sm'], self::START_MODES, true))
			throw new \UnexpectedValueException("$this->name: unknown pm or sm value");
		$layouts = $this->layouts;
		$buttons = $this->buttons;
		$notes   = $this->notes;
		if (isset($values['c'])) {
			$controls = [];
			foreach (explode(',', $values['c']) as $index => $slot) {
				foreach ($slot === '' ? [] : explode('+', $slot) as $control) {
					$ways = explode(':', $control);
					$controls[$index + 1][] = [array_shift($ways), $ways];
				}
			}
			[$layouts, $notes] = self::layouts($controls);
		}
		if (isset($values['b'])) {
			$list    = array_map('intval', explode(',', $values['b']));
			$buttons = [];
			foreach (array_keys($layouts) as $player)
				$buttons[$player] = count($list) === 1 ? $list[0] : $list[$player - 1];
		}
		return new self(
			$this->name, $this->sourcefile, $this->cloneof,
			$this->isBios, $this->isDevice, $this->isMechanical, $this->isRunnable,
			(int) ($values['ps'] ?? $this->players),
			(int) ($values['cs'] ?? $this->coins),
			$this->types, $layouts, $buttons, $notes,
			$values['pm'] ?? $this->playMode,
			$values['sm'] ?? $this->startMode,
		);
	}

	/**
	 * L content per player: joysticks expanded to one `joy` each, controls with ways first.
	 *
	 * @param array<int, list<array{string, string[]}>> $controls type and ways per player number.
	 * @return array{array<int, string>, string[]} layouts and review notes.
	 */
	private static function layouts(array $controls): array {
		$layouts = $notes = [];
		foreach ($controls as $player => $list) {
			$elements = [];
			foreach ($list as [$type, $ways]) {
				if ($type === 'stick') {
					$elements[] = ['joy', 'analog'];
					continue;
				}
				if (in_array($type, self::TYPES, true)) {
					$elements[] = [$type, ''];
					continue;
				}
				if (!in_array($type, self::JOYSTICKS, true))
					$notes[] = "unknown_control $type";
				$sticks = $type === 'doublejoy' ? 2 : ($type === 'triplejoy' ? 3 : 1);
				for ($stick = 0; $stick < $sticks; ++$stick)
					$elements[] = ['joy', $ways[$stick] ?? ''];
			}
			usort($elements, fn(array $a, array $b): int => ($a[1] === '') <=> ($b[1] === ''));
			$layouts[$player] = implode('', array_map(
				fn(array $c): string => $c[1] === '' ? "<C t=\"$c[0]\"/>" : "<C t=\"$c[0]\" w=\"$c[1]\"/>",
				$elements
			));
		}
		return [$layouts, $notes];
	}
}
