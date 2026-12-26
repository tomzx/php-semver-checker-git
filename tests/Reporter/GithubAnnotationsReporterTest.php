<?php

namespace PHPSemVerCheckerGit\Tests\Reporter;

use PHPSemVerChecker\Operation\Operation;
use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;
use PHPSemVerCheckerGit\Reporter\GithubAnnotationsReporter;
use PHPSemVerCheckerGit\Reporter\LocationMapper;
use PHPUnit\Framework\TestCase;

class GithubAnnotationsReporterTest extends TestCase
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

	public function testWritesAnnotationsForEachLevel(): void
	{
		$report = new Report();
		$report->addClass($this->createOperation(Level::MAJOR, '/work/repo/src/Foo.php', 0, 'V006', 'Method has been removed.', 'Foo::bar'));
		$report->addFunction($this->createOperation(Level::MINOR, '/work/repo/src/Bar.php', 5, 'V005', 'Function added.', 'bar'));
		$report->addTrait($this->createOperation(Level::PATCH, '/work/repo/src/Baz.php', 9, 'V003', 'Trait changed.', ''));

		$path = $this->temporaryDirectory . '/annotations.json';
		$mapper = new LocationMapper('/work/repo', ['/tmp/worktree' => '/work/repo']);
		$reporter = new GithubAnnotationsReporter($report, $path, $mapper);

		$output = $reporter->getOutput();

		$this->assertCount(3, $output);
		$this->assertSame([
			'file' => 'src/Foo.php',
			'line' => 1,
			'title' => 'Semantic versioning MAJOR (V006)',
			'message' => 'Method has been removed. (Foo::bar)',
			'annotation_level' => 'failure',
		], $output[0]);
		$this->assertSame('warning', $output[1]['annotation_level']);
		$this->assertSame('Function added. (bar)', $output[1]['message']);
		$this->assertSame('notice', $output[2]['annotation_level']);
		$this->assertSame('Trait changed.', $output[2]['message']);

		$reporter->output();
		$this->assertSame($output, json_decode((string) file_get_contents($path), true));
	}

	private function createOperation(int $level, string $location, int $line, string $code, string $reason, string $target): Operation
	{
		$operation = $this->createMock(Operation::class);
		$operation->method('getLevel')->willReturn($level);
		$operation->method('getLocation')->willReturn($location);
		$operation->method('getLine')->willReturn($line);
		$operation->method('getCode')->willReturn($code);
		$operation->method('getReason')->willReturn($reason);
		$operation->method('getTarget')->willReturn($target);
		return $operation;
	}
}
