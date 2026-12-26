<?php

namespace PHPSemVerCheckerGit\Tests\Support;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

abstract class RepositoryTestCase extends TestCase
{
	protected string $temporaryDirectory;
	protected string $binary;

	protected function setUp(): void
	{
		parent::setUp();

		$this->binary = dirname(__DIR__, 2) . '/bin/php-semver-checker-git';
		$this->temporaryDirectory = sys_get_temp_dir() . '/php-semver-checker-git-' . bin2hex(random_bytes(8));
		mkdir($this->temporaryDirectory, 0777, true);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->temporaryDirectory);

		parent::tearDown();
	}

	protected function initializeRepository(): void
	{
		$this->runGit(['init', '-q']);
		$this->runGit(['config', 'user.email', 'test@example.com']);
		$this->runGit(['config', 'user.name', 'Test']);
	}

	protected function writeRepositoryFile(string $relativePath, string $contents): void
	{
		$path = $this->temporaryDirectory . '/' . $relativePath;
		$directory = dirname($path);
		if (!is_dir($directory)) {
			mkdir($directory, 0777, true);
		}
		file_put_contents($path, $contents);
	}

	protected function commitAll(string $message): string
	{
		$this->runGit(['add', '-A']);
		$this->runGit(['commit', '-qm', $message]);
		return trim($this->runGit(['rev-parse', 'HEAD']));
	}

	protected function runCli(array $arguments): array
	{
		$process = new Process(array_merge([PHP_BINARY, $this->binary], $arguments), $this->temporaryDirectory);
		$process->run();
		return [$process->getExitCode(), $process->getOutput(), $process->getErrorOutput()];
	}

	protected function runGit(array $arguments): string
	{
		$process = new Process(array_merge(['git'], $arguments), $this->temporaryDirectory);
		$process->mustRun();
		return $process->getOutput();
	}

	protected function removeDirectory(string $directory): void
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
