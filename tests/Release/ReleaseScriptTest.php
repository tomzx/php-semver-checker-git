<?php

namespace PHPSemVerCheckerGit\Tests\Release;

use PHPSemVerCheckerGit\Release\Release;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

require_once __DIR__ . '/../../scripts/Release.php';

class ReleaseScriptTest extends TestCase
{
	private string $temporaryDirectory;

	protected function setUp(): void
	{
		parent::setUp();

		$this->temporaryDirectory = sys_get_temp_dir() . '/php-semver-checker-git-release-' . bin2hex(random_bytes(8));
		mkdir($this->temporaryDirectory, 0777, true);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->temporaryDirectory);

		parent::tearDown();
	}

	public function testDryRunAndLocalRelease(): void
	{
		[$repository, $origin] = $this->createReleaseRepository();
		$initialHead = trim($this->git($repository, ['rev-parse', 'HEAD']));

		$dryRun = $this->runRelease($repository, ['0.13.0', '--dry-run', '--skip-tests']);
		$this->assertSame(0, $dryRun['code'], $dryRun['stdout'] . $dryRun['stderr']);
		$this->assertStringContainsString('Release v0.13.0 (previous tag: v0.12.0)', $dryRun['stdout']);
		$this->assertStringContainsString('Branch alias: 0.13-dev -> 0.14-dev', $dryRun['stdout']);
		$this->assertStringContainsString('Would commit the composer branch alias bump to 0.14-dev and push it.', $dryRun['stdout']);
		$this->assertSame('', trim($this->git($repository, ['status', '--porcelain'])));
		$this->assertSame($initialHead, trim($this->git($repository, ['rev-parse', 'HEAD'])));
		$this->assertSame('', trim($this->git($repository, ['tag', '--list', 'v0.13.0'])));

		$release = $this->runRelease($repository, ['0.13.0', '--no-push', '--skip-tests']);
		$this->assertSame(0, $release['code'], $release['stdout'] . $release['stderr']);
		$this->assertStringContainsString('Released v0.13.0.', $release['stdout']);

		$changelog = (string) file_get_contents($repository . '/CHANGELOG.md');
		$this->assertStringContainsString('## <a name="v0.13.0"></a>v0.13.0 (' . date('Y-m-d') . ')', $changelog);
		$this->assertStringContainsString('### Added', $changelog);
		$this->assertStringContainsString('* New release feature', $changelog);
		$this->assertStringContainsString('[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.12.0...v0.13.0)', $changelog);

		$composerJson = (string) file_get_contents($repository . '/composer.json');
		$composer = json_decode($composerJson, true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame('0.14-dev', $composer['extra']['branch-alias']['dev-master']);
		$composerLock = (string) file_get_contents($repository . '/composer.lock');
		$lock = json_decode($composerLock, true, 512, JSON_THROW_ON_ERROR);
		$this->assertSame(Release::composerContentHash($composerJson), $lock['content-hash']);

		$this->assertSame('', trim($this->git($repository, ['status', '--porcelain'])));
		$this->assertSame('Bump composer branch-alias to 0.14-dev', trim($this->git($repository, ['log', '-1', '--pretty=%s'])));
		$this->assertSame(
			trim($this->git($repository, ['rev-parse', 'HEAD~1'])),
			trim($this->git($repository, ['rev-list', '-n', '1', 'v0.13.0']))
		);
		$this->assertSame('', trim($this->git($repository, ['ls-remote', $origin, 'refs/tags/v0.13.0'])));
		$this->assertStringStartsWith($initialHead, trim($this->git($repository, ['ls-remote', $origin, 'refs/heads/master'])));
	}

	public function testRejectsUnsafeRepositoryStates(): void
	{
		[$repository] = $this->createReleaseRepository();

		file_put_contents($repository . '/dirty.txt', 'dirty');
		$dirty = $this->runRelease($repository, ['0.13.0', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $dirty['code']);
		$this->assertStringContainsString('The working tree must be clean before preparing a release.', $dirty['stderr'] . $dirty['stdout']);
		unlink($repository . '/dirty.txt');

		$this->git($repository, ['checkout', '-q', '-b', 'feature']);
		$branch = $this->runRelease($repository, ['0.13.0', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $branch['code']);
		$this->assertStringContainsString('Releases must be prepared from the master branch.', $branch['stderr'] . $branch['stdout']);
		$this->git($repository, ['checkout', '-q', 'master']);

		$existing = $this->runRelease($repository, ['0.12.0', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $existing['code']);
		$this->assertStringContainsString('Tag v0.12.0 already exists.', $existing['stderr'] . $existing['stdout']);

		$lower = $this->runRelease($repository, ['0.11.0', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $lower['code']);
		$this->assertStringContainsString('Version 0.11.0 must be greater than the latest tag v0.12.0.', $lower['stderr'] . $lower['stdout']);

		file_put_contents($repository . '/unpushed.txt', 'unpushed');
		$this->git($repository, ['add', 'unpushed.txt']);
		$this->git($repository, ['commit', '-qm', 'local only']);
		$remote = $this->runRelease($repository, ['0.13.0', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $remote['code']);
		$this->assertStringContainsString('Local master must match origin/master before preparing a release.', $remote['stderr'] . $remote['stdout']);
	}

	public function testReleaseScriptArgumentValidation(): void
	{
		[$repository] = $this->createReleaseRepository();

		$help = $this->runRelease($repository, ['--help']);
		$this->assertSame(0, $help['code']);
		$this->assertStringContainsString('Usage: php scripts/release.php', $help['stdout']);

		$missing = $this->runRelease($repository, []);
		$this->assertSame(1, $missing['code']);
		$this->assertStringContainsString('Usage: php scripts/release.php', $missing['stderr']);

		$unknown = $this->runRelease($repository, ['0.13.0', '--unknown', '--skip-tests']);
		$this->assertSame(1, $unknown['code']);
		$this->assertStringContainsString('Unknown option: --unknown', $unknown['stderr']);

		$invalid = $this->runRelease($repository, ['0.13', '--dry-run', '--skip-tests']);
		$this->assertSame(1, $invalid['code']);
		$this->assertStringContainsString('Version must use the X.Y.Z format.', $invalid['stderr']);
	}

	/**
	 * @return array{0: string, 1: string}
	 */
	private function createReleaseRepository(): array
	{
		$base = $this->temporaryDirectory;
		$repository = $base . '/repository';
		$origin = $base . '/origin.git';
		mkdir($repository . '/scripts', 0777, true);
		mkdir($repository . '/vendor/bin', 0777, true);
		$process = new Process(['git', 'init', '--bare', '-q', $origin], $base);
		$process->mustRun();
		$process = new Process(['git', 'init', '-q', $repository], $base);
		$process->mustRun();
		$this->git($repository, ['symbolic-ref', 'HEAD', 'refs/heads/master']);
		$this->git($repository, ['config', 'user.email', 'release@example.com']);
		$this->git($repository, ['config', 'user.name', 'Release Test']);

		$projectRoot = dirname(__DIR__, 2);
		foreach (['Changelog.php', 'Release.php', 'release.php', 'extract-release-notes.php'] as $script) {
			copy($projectRoot . '/scripts/' . $script, $repository . '/scripts/' . $script);
		}
		copy($projectRoot . '/composer.json', $repository . '/composer.json');
		copy($projectRoot . '/composer.lock', $repository . '/composer.lock');
		file_put_contents($repository . '/vendor/bin/phpunit', "#!/usr/bin/env php\n<?php exit(0);\n");
		file_put_contents($repository . '/CHANGELOG.md', <<<'MD'
# Changelog

This project follows [Semantic Versioning 2.0.0](http://semver.org/).

## <a name="unreleased"></a>Unreleased
### Added
* New release feature

## <a name="v0.12.0"></a>v0.12.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.11.0...v0.12.0)
### Added
* Previous feature
MD);

		$this->git($repository, ['add', '-A']);
		$this->git($repository, ['commit', '-qm', 'initial']);
		$this->git($repository, ['tag', 'v0.12.0']);
		$this->git($repository, ['remote', 'add', 'origin', 'https://github.com/tomzx/php-semver-checker-git.git']);
		$this->git($repository, ['remote', 'set-url', '--push', 'origin', $origin]);
		$this->git($repository, ['push', '-q', 'origin', 'master']);
		$this->git($repository, ['push', '-q', 'origin', 'v0.12.0']);

		return [$repository, $origin];
	}

	/**
	 * @param string[] $arguments
	 * @return array{code: int, stdout: string, stderr: string}
	 */
	private function runRelease(string $repository, array $arguments): array
	{
		$process = new Process(
			array_merge([PHP_BINARY, $repository . '/scripts/release.php'], $arguments),
			$repository
		);
		$process->run();
		return [
			'code' => $process->getExitCode() ?? 1,
			'stdout' => $process->getOutput(),
			'stderr' => $process->getErrorOutput(),
		];
	}

	/**
	 * @param string[] $arguments
	 */
	private function git(string $directory, array $arguments): string
	{
		$process = new Process(array_merge(['git'], $arguments), $directory);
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
