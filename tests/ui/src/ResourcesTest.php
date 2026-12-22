<?php

declare(strict_types=1);

namespace LEDSpicerTools\Ui;

use LEDSpicerTools\Tests\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ResourcesTest extends TestCase {

	use TempDirectory;

	public function testRowsWithoutSourceAreLeftOutAndTypesKeepTheirOrder(): void {
		$resources = new Resources($this->temp);
		$resources->save([['movies', '/a/videos/'], ['snap', ' '], ['movies', '/b/videos'], ['snap', '/c/snap']]);
		$this->assertSame(['movies' => ['/a/videos', '/b/videos'], 'snap' => ['/c/snap']], $resources->sources());
		$this->expectException(\InvalidArgumentException::class);
		$resources->save([['posters', '/p']]);
	}
}
