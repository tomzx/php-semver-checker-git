<?php

namespace PHPSemVerCheckerGit\Tests\Reporter;

use PHPSemVerChecker\Operation\Operation;
use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;
use PHPSemVerCheckerGit\Reporter\JsonReporter;
use PHPSemVerCheckerGit\Reporter\LocationMapper;
use PHPUnit\Framework\TestCase;

class JsonReporterTest extends TestCase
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

	public function testMapsLocationsInOutput(): void
	{
		$report = $this->createReport();
		$path = $this->temporaryDirectory . '/report.json';
		$mapper = new LocationMapper('/work/repo', ['/tmp/worktree' => '/work/repo']);
		$reporter = new JsonReporter($report, $path, 'before-hash', 'after-hash', null, $mapper);

		$output = $reporter->getOutput();

		$this->assertSame('before-hash', $output['before']);
		$this->assertSame('after-hash', $output['after']);
		$this->assertSame('MAJOR', $output['delta']['level']);
		$this->assertSame('/work/repo/src/Foo.php', $output['delta']['changes']['class'][0]['location']);

		$reporter->output();
		$this->assertSame($output, json_decode((string) file_get_contents($path), true));
	}

	public function testKeepsRawLocationsWithoutMapper(): void
	{
		$report = $this->createReport();
		$path = $this->temporaryDirectory . '/report.json';
		$reporter = new JsonReporter($report, $path, 'before-hash', 'after-hash');

		$output = $reporter->getOutput();

		$this->assertSame('/tmp/worktree/src/Foo.php', $output['delta']['changes']['class'][0]['location']);
	}

	private function createReport(): Report
	{
		$operation = $this->createMock(Operation::class);
		$operation->method('getLevel')->willReturn(Level::MAJOR);
		$operation->method('getLocation')->willReturn('/tmp/worktree/src/Foo.php');
		$operation->method('getLine')->willReturn(3);
		$operation->method('getCode')->willReturn('V006');
		$operation->method('getReason')->willReturn('Method has been removed.');
		$operation->method('getTarget')->willReturn('Foo::bar');

		$report = new Report();
		$report->addClass($operation);
		return $report;
	}
}
