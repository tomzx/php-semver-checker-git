<?php

namespace PHPSemVerCheckerGit\Tests\Console\Command;

use PHPSemVerCheckerGit\Tests\Support\RepositoryTestCase;

class SafetyIntegrationTest extends RepositoryTestCase
{
	private string $beforeHash;
	private string $afterHash;
	private string $initialBranch;

	protected function setUp(): void
	{
		parent::setUp();

		$this->initializeRepository();
		$this->writeRepositoryFile('src/Foo.php', "<?php\nclass Foo { public function bar() {} }\n");
		$this->beforeHash = $this->commitAll('before');
		$this->runGit(['tag', 'v1.0.0']);
		$this->writeRepositoryFile('src/Foo.php', "<?php\nclass Foo {}\n");
		$this->afterHash = $this->commitAll('after');
		$this->initialBranch = trim($this->runGit(['branch', '--show-current']));
	}

	public function testCompareRestoresBranchAfterParseError(): void
	{
		$this->writeRepositoryFile('src/Foo.php', "<?php\nclass Foo { public function broken( {\n");
		$brokenHash = $this->commitAll('broken');

		[$exitCode] = $this->runCli([
			'compare',
			'v1.0.0',
			'HEAD',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertNotSame(0, $exitCode);
		$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));
		$this->assertSame('', trim($this->runGit(['status', '--porcelain'])));
		$this->assertSame($brokenHash, trim($this->runGit(['rev-parse', 'HEAD'])));
	}

	public function testSuggestRestoresBranchAfterParseError(): void
	{
		$this->writeRepositoryFile('src/Foo.php', "<?php\nclass Foo { public function broken( {\n");
		$this->commitAll('broken');

		[$exitCode] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertNotSame(0, $exitCode);
		$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));
		$this->assertSame('', trim($this->runGit(['status', '--porcelain'])));
	}

	public function testCompareRequiresBothRevisions(): void
	{
		[$exitCode, $output, $errorOutput] = $this->runCli([
			'compare',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertNotSame(0, $exitCode);
		$this->assertStringContainsString('The before and after arguments are required unless --uncommitted is used.', $output . $errorOutput);
	}

	public function testCompareUncommittedRejectsAfterRevision(): void
	{
		[$exitCode, $output, $errorOutput] = $this->runCli([
			'compare',
			'--uncommitted',
			'v1.0.0',
			'HEAD',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertNotSame(0, $exitCode);
		$this->assertStringContainsString('The after argument cannot be used with --uncommitted.', $output . $errorOutput);
	}

	public function testCompareUncommittedAgainstExplicitRevision(): void
	{
		$reportPath = sys_get_temp_dir() . '/php-semver-checker-git-report-' . bin2hex(random_bytes(8)) . '.json';
		try {
			[$exitCode, $output] = $this->runCli([
				'compare',
				'--uncommitted',
				'v1.0.0',
				'--include-before=src',
				'--include-after=src',
				'--to-json=' . $reportPath,
				'--no-ansi',
			]);

			$this->assertSame(0, $exitCode);
			$this->assertStringContainsString('Suggested semantic versioning change: MAJOR', $output);
			$this->assertSame('', trim($this->runGit(['status', '--porcelain'])));
			$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));

			$report = json_decode((string) file_get_contents($reportPath), true);
			$this->assertSame($this->beforeHash, $report['before']);
			$this->assertSame('WORKTREE', $report['after']);
		} finally {
			if (is_file($reportPath)) {
				unlink($reportPath);
			}
		}
	}

	public function testSuggestRequiresAllowDetachedOnDetachedHead(): void
	{
		$this->runGit(['checkout', '-q', $this->afterHash]);

		[$exitCode, $output, $errorOutput] = $this->runCli([
			'suggest',
			'--only-version',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertNotSame(0, $exitCode);
		$this->assertStringContainsString('You are on a detached HEAD, aborting.', $output . $errorOutput);
	}

	public function testSuggestSupportsTagConstraintsAndRejectsInvalidOnes(): void
	{
		$this->runGit(['tag', 'v2.0.0']);

		[$exitCode, $output] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--tag=~1.0',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertSame(0, $exitCode);
		$this->assertSame("2.0.0\n", $output);

		[$invalidExitCode, $invalidOutput, $invalidError] = $this->runCli([
			'suggest',
			'--only-version',
			'--allow-detached',
			'--tag=not a constraint',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertSame(1, $invalidExitCode);
		$this->assertStringContainsString('No tags to suggest against', $invalidOutput . $invalidError);
		$this->assertSame($this->initialBranch, trim($this->runGit(['branch', '--show-current'])));
	}

	public function testHistoryRequiresTwoSemanticTags(): void
	{
		$this->runGit(['tag', 'latest']);

		[$exitCode, $output, $errorOutput] = $this->runCli([
			'history',
			'--include-before=src',
			'--include-after=src',
			'--no-ansi',
		]);

		$this->assertSame(1, $exitCode);
		$this->assertStringContainsString('At least two semantic version tags are required.', $output . $errorOutput);
		$this->assertSame('', trim($this->runGit(['status', '--porcelain'])));
	}
}
