<?php

namespace PHPSemVerCheckerGit\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class CliIntegrationTest extends TestCase
{
	private string $temporaryDirectory;
	private string $binary;
	private string $beforeHash;
	private string $afterHash;
	private string $initialBranch;

	protected function setUp(): void
	{
		parent::setUp();

		$this->binary = dirname(__DIR__, 3).'/bin/php-semver-checker-git';
		$this->temporaryDirectory = sys_get_temp_dir().'/php-semver-checker-git-'.bin2hex(random_bytes(8));
		mkdir($this->temporaryDirectory.'/src', 0777, true);

		$this->runGit(['init', '-q']);
		$this->runGit(['config', 'user.email', 'test@example.com']);
		$this->runGit(['config', 'user.name', 'Test']);
		file_put_contents($this->temporaryDirectory.'/src/Foo.php', "<?php\nclass Foo { public function bar() {} }\n");
		$this->runGit(['add', '.']);
		$this->runGit(['commit', '-qm', 'before']);
		$this->runGit(['tag', 'v1.0.0']);
		$this->beforeHash = trim($this->runGit(['rev-parse', 'HEAD']));

		file_put_contents($this->temporaryDirectory.'/src/Foo.php', "<?php\nclass Foo {}\n");
		$this->runGit(['add', '.']);
		$this->runGit(['commit', '-qm', 'after']);
		$this->afterHash = trim($this->runGit(['rev-parse', 'HEAD']));
		$this->initialBranch = trim($this->runGit(['branch', '--show-current']));

	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->temporaryDirectory);

		parent::tearDown();
	}

	public function testCompareWithHeadAsAfterScansBothRevisions()
	{
		$outputPath = $this->temporaryDirectory.'/report.json';
		[$exitCode, $output] = $this->runCli([
			'compare',
			'v1.0.0',
			'HEAD',
			'--include-before=src',
			'--include-after=src',
			'--to-json='.$outputPath,
		]);

		$this->assertSame(0, $exitCode);
		$this->assertStringContainsString('Suggested semantic versioning change: MAJOR', $output);
		$this->assertStringNotContainsString('Suggested semantic versioning change: NONE', $output);
		$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));

		$json = json_decode(file_get_contents($outputPath), true);
		$this->assertSame($this->beforeHash, $json['before']);
		$this->assertSame($this->afterHash, $json['after']);
	}

	public function testCompareWritesGithubAnnotations()
	{
		$annotationsPath = $this->temporaryDirectory.'/annotations.json';
		[$exitCode] = $this->runCli([
			'compare',
			'v1.0.0',
			'HEAD',
			'--include-before=src',
			'--include-after=src',
			'--to-github-annotations='.$annotationsPath,
		]);

		$this->assertSame(0, $exitCode);
		$annotations = json_decode(file_get_contents($annotationsPath), true);
		$this->assertIsArray($annotations);
		$this->assertCount(1, $annotations);
		$this->assertSame('src/Foo.php', $annotations[0]['file']);
		$this->assertSame(2, $annotations[0]['line']);
		$this->assertSame('failure', $annotations[0]['annotation_level']);
		$this->assertSame('Semantic versioning MAJOR (V006)', $annotations[0]['title']);
		$this->assertStringContainsString('Method has been removed.', $annotations[0]['message']);
	}

	public function testCompareUncommittedChangesAgainstHead()
	{
		$newFoo = "<?php\nclass Foo { public function baz() {} }\n";
		$newBar = "<?php\nclass Bar {}\n";
		file_put_contents($this->temporaryDirectory.'/src/Foo.php', $newFoo);
		file_put_contents($this->temporaryDirectory.'/src/Bar.php', $newBar);

		$annotationsPath = $this->temporaryDirectory.'/annotations.json';
		$jsonPath = $this->temporaryDirectory.'/report.json';
		[$exitCode, $output] = $this->runCli([
			'compare',
			'--uncommitted',
			'--include-before=src',
			'--include-after=src',
			'--to-github-annotations='.$annotationsPath,
			'--to-json='.$jsonPath,
		]);

		$this->assertSame(0, $exitCode);
		$this->assertStringContainsString('Suggested semantic versioning change: MAJOR', $output);
		$this->assertSame($newFoo, file_get_contents($this->temporaryDirectory.'/src/Foo.php'));
		$this->assertSame($newBar, file_get_contents($this->temporaryDirectory.'/src/Bar.php'));
		$this->assertStringContainsString('M src/Foo.php', $this->runGit(['status', '--porcelain']));
		$this->assertStringContainsString('?? src/Bar.php', $this->runGit(['status', '--porcelain']));

		$annotations = json_decode(file_get_contents($annotationsPath), true);
		$annotatedFiles = array_column($annotations, 'file');
		$this->assertContains('src/Foo.php', $annotatedFiles);
		$this->assertContains('src/Bar.php', $annotatedFiles);

		$report = json_decode(file_get_contents($jsonPath), true);
		$this->assertSame($this->afterHash, $report['before']);
		$this->assertSame('WORKTREE', $report['after']);
	}

	public function testSuggestUsesPreviousTagWhenHeadMatchesSelectedTag()
	{
		$this->runGit(['tag', 'v2.0.0']);

		[$exitCode, $output] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--include-before=src',
			'--include-after=src',
		]);

		$this->assertSame(0, $exitCode);
		$this->assertSame("3.0.0\n", $output);
		$this->assertSame('v2.0.0', trim($this->runGit(['describe', '--tags', '--exact-match', 'HEAD'])));
	}

	public function testHistoryComparesConsecutiveTags()
	{
		$this->runGit(['tag', 'v2.0.0']);
		file_put_contents($this->temporaryDirectory.'/src/Foo.php', "<?php\nclass Foo { public function baz() {} }\n");
		$this->runGit(['add', '.']);
		$this->runGit(['commit', '-qm', 'third']);
		$this->runGit(['tag', 'v2.1.0']);

		$jsonPath = $this->temporaryDirectory.'/history.json';
		[$exitCode, $output] = $this->runCli([
			'history',
			'--include-before=src',
			'--include-after=src',
			'--to-json='.$jsonPath,
		]);

		$this->assertSame(0, $exitCode);
		$this->assertStringContainsString('Initial tag', $output);
		$this->assertStringContainsString('Suggested tag', $output);
		$this->assertSame('', $this->runGit(['status', '--porcelain', '--untracked-files=no']));

		$history = json_decode(file_get_contents($jsonPath), true);
		$this->assertSame([
			[
				'initial_tag' => 'v1.0.0',
				'final_tag' => 'v2.0.0',
				'suggested_tag' => '2.0.0',
				'matches' => true,
			],
			[
				'initial_tag' => 'v2.0.0',
				'final_tag' => 'v2.1.0',
				'suggested_tag' => '3.0.0',
				'matches' => false,
			],
		], $history);

		$parallelJsonPath = $this->temporaryDirectory.'/history-parallel.json';
		[$parallelExitCode] = $this->runCli([
			'history',
			'--jobs=2',
			'--include-before=src',
			'--include-after=src',
			'--to-json='.$parallelJsonPath,
		]);
		$this->assertSame(0, $parallelExitCode);
		$this->assertSame($history, json_decode(file_get_contents($parallelJsonPath), true));
	}

	public function testSuggestOutputsOnlySuggestedVersion()
	{
		[$exitCode, $output, $errorOutput] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--include-before=src',
			'--include-after=src',
		]);

		$this->assertSame(0, $exitCode);
		$this->assertSame("2.0.0\n", $output);
		$this->assertSame('', $errorOutput);
		$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));
	}

	public function testSuggestOnlyVersionWritesErrorsToStderr()
	{
		$this->runGit(['tag', '-d', 'v1.0.0']);

		[$exitCode, $output, $errorOutput] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--include-before=src',
			'--include-after=src',
		]);

		$this->assertSame(1, $exitCode);
		$this->assertSame('', $output);
		$this->assertStringContainsString('No tags to suggest against', $errorOutput);
	}

	public function testSuggestOnlyVersionCanBeEnabledByConfiguration()
	{
		$configPath = $this->temporaryDirectory.'/php-semver-checker-git.yml';
		file_put_contents($configPath, "only-version: true\nallow-detached: true\ninclude-before: src\ninclude-after: src\n");

		[$exitCode, $output] = $this->runCli(['suggest', '--config='.$configPath]);

		$this->assertSame(0, $exitCode);
		$this->assertSame("2.0.0\n", $output);
	}

	public function testSuggestDefaultOutputStillReportsVersions()
	{
		[$exitCode, $output] = $this->runCli([
			'suggest',
			'--allow-detached',
			'--include-before=src',
			'--include-after=src',
		]);

		$this->assertSame(0, $exitCode);
		$this->assertStringContainsString('Initial semantic version: 1.0.0', $output);
		$this->assertStringContainsString('Suggested semantic version: 2.0.0', $output);
	}

	private function runCli(array $arguments): array
	{
		$process = new Process(array_merge([PHP_BINARY, $this->binary], $arguments), $this->temporaryDirectory);
		$process->run();
		return [$process->getExitCode(), $process->getOutput(), $process->getErrorOutput()];
	}

	private function runGit(array $arguments): string
	{
		$process = new Process(array_merge(['git'], $arguments), $this->temporaryDirectory);
		$process->mustRun();
		return $process->getOutput();
	}

	private function removeDirectory(string $directory): void
	{
		if (!is_dir($directory)) {
			return;
		}
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $item) {
			if ($item->isDir() && !$item->isLink()) {
				rmdir($item->getPathname());
			} else {
				unlink($item->getPathname());
			}
		}
		rmdir($directory);
	}
}
