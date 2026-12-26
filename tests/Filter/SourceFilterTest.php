<?php

namespace PHPSemVerCheckerGit\Tests\Filter;

use PHPSemVerCheckerGit\Filter\SourceFilter;
use PHPUnit\Framework\TestCase;

class SourceFilterTest extends TestCase
{
	private string $temporaryDirectory;

	protected function setUp(): void
	{
		parent::setUp();

		$this->temporaryDirectory = sys_get_temp_dir() . '/php-semver-checker-git-' . bin2hex(random_bytes(8));
		mkdir($this->temporaryDirectory, 0777, true);
	}

	protected function tearDown(): void
	{
		foreach (glob($this->temporaryDirectory . '/*') ?: [] as $file) {
			unlink($file);
		}
		rmdir($this->temporaryDirectory);

		parent::tearDown();
	}

	public function testKeepsOnlyModifiedFilesPresentInTheBeforeList(): void
	{
		$first = $this->temporaryDirectory . '/First.php';
		$second = $this->temporaryDirectory . '/Second.php';
		$missing = $this->temporaryDirectory . '/Missing.php';
		file_put_contents($first, "<?php\n");
		file_put_contents($second, "<?php\n");

		$filter = new SourceFilter();

		$this->assertSame(
			[$first, $second],
			$filter->filter([$first, $second], [$first, $missing, $second])
		);
		$this->assertSame([], $filter->filter([$first], [$second]));
	}
}
