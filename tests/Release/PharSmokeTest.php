<?php

namespace PHPSemVerCheckerGit\Tests\Release;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class PharSmokeTest extends TestCase
{
	public function testSmokeScriptPassesAgainstRepositoryBinary(): void
	{
		$projectRoot = dirname(__DIR__, 2);
		$process = new Process([
			PHP_BINARY,
			$projectRoot . '/scripts/smoke-test-phar.php',
			$projectRoot . '/bin/php-semver-checker-git',
		]);
		$process->setTimeout(60);
		$process->run();

		$this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
		$this->assertStringContainsString('PHAR smoke test passed.', $process->getOutput());
	}
}
