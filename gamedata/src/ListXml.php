<?php

declare(strict_types=1);

namespace LEDSpicerTools\GameData;

/**
 * A -listxml dump read as a stream: the header first, then one machine at a time.
 */
final class ListXml {

	/// Full build string, e.g. "0.264 (mame0264)".
	public readonly string $build;

	/// Release number, e.g. "0.264".
	public readonly string $version;

	private \XMLReader $reader;

	public function __construct(string $path) {
		$this->reader = \XMLReader::open($path);
		while ($this->reader->read() && $this->reader->nodeType !== \XMLReader::ELEMENT);
		if ($this->reader->name !== 'mame')
			throw new \UnexpectedValueException("$path: not a MAME -listxml file");
		$this->build   = (string) $this->reader->getAttribute('build');
		$this->version = explode(' ', $this->build)[0];
	}

	/**
	 * @return \Generator<Machine>
	 */
	public function machines(): \Generator {
		while ($this->reader->read() && $this->reader->name !== 'machine');
		while ($this->reader->name === 'machine') {
			yield Machine::fromXml($this->reader->expand());
			$this->reader->next('machine');
		}
		$this->reader->close();
	}
}
