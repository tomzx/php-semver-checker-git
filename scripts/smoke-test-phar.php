#!/usr/bin/env php
<?php
declare(strict_types=1);

if ($argc < 2 || $argv[1] === '') {
	fwrite(STDERR, "Usage: php scripts/smoke-test-phar.php <path-to-phar-or-binary>\n");
	exit(1);
}

$binary = realpath($argv[1]);
if ($binary === false || !is_file($binary)) {
	fwrite(STDERR, sprintf("Could not find PHAR or binary: %s\n", $argv[1]));
	exit(1);
}

/**
 * @param string[] $command
 * @return array{code: int, stdout: string, stderr: string}
 */
function runCommand(array $command, string $workingDirectory): array
{
	$process = proc_open(
		$command,
		[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
		$pipes,
		$workingDirectory
	);
	if (!is_resource($process)) {
		throw new RuntimeException('Could not start: ' . implode(' ', $command));
	}
	fclose($pipes[0]);
	$stdout = stream_get_contents($pipes[1]);
	$stderr = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$code = proc_close($process);

	return ['code' => $code, 'stdout' => $stdout ?: '', 'stderr' => $stderr ?: ''];
}

/**
 * @param string[] $arguments
 */
function runGit(array $arguments, string $workingDirectory): string
{
	$result = runCommand(array_merge(['git'], $arguments), $workingDirectory);
	if ($result['code'] !== 0) {
		throw new RuntimeException(sprintf(
			'git %s failed: %s',
			implode(' ', $arguments),
			trim($result['stderr'] !== '' ? $result['stderr'] : $result['stdout'])
		));
	}
	return $result['stdout'];
}

/**
 * @param string[] $arguments
 * @return array{code: int, stdout: string, stderr: string}
 */
function runCli(string $binary, array $arguments, string $workingDirectory): array
{
	return runCommand(array_merge([PHP_BINARY, $binary], $arguments), $workingDirectory);
}

function assertTrue(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function assertContains(string $needle, string $haystack, string $message): void
{
	assertTrue(str_contains($haystack, $needle), $message . "\nOutput:\n" . $haystack);
}

function removeDirectory(string $directory): void
{
	if (!is_dir($directory)) {
		return;
	}
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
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

$baseDirectory = sys_get_temp_dir() . '/php-semver-checker-git-smoke-' . bin2hex(random_bytes(8));
$repositoryDirectory = $baseDirectory . '/repository';
$artifactsDirectory = $baseDirectory . '/artifacts';
mkdir($repositoryDirectory . '/src', 0777, true);
mkdir($artifactsDirectory, 0777, true);

try {
	runGit(['init', '-q'], $repositoryDirectory);
	runGit(['config', 'user.email', 'smoke@example.com'], $repositoryDirectory);
	runGit(['config', 'user.name', 'Smoke Test'], $repositoryDirectory);

	file_put_contents($repositoryDirectory . '/src/Foo.php', "<?php\nclass Foo { public function bar() {} }\n");
	runGit(['add', '.'], $repositoryDirectory);
	runGit(['commit', '-qm', 'before'], $repositoryDirectory);
	runGit(['tag', 'v1.0.0'], $repositoryDirectory);
	$initialBranch = trim(runGit(['branch', '--show-current'], $repositoryDirectory));

	file_put_contents($repositoryDirectory . '/src/Foo.php', "<?php\nclass Foo { public function baz() { return 1; } }\n");
	runGit(['add', '.'], $repositoryDirectory);
	runGit(['commit', '-qm', 'after'], $repositoryDirectory);

	$compare = runCli($binary, [
		'compare',
		'v1.0.0',
		'HEAD',
		'--include-before=src',
		'--include-after=src',
		'--to-github-annotations=' . $artifactsDirectory . '/annotations.json',
		'--no-ansi',
	], $repositoryDirectory);
	assertTrue($compare['code'] === 0, 'compare should exit successfully: ' . $compare['stderr'] . $compare['stdout']);
	assertContains('Suggested semantic versioning change: MAJOR', $compare['stdout'], 'compare should detect a MAJOR change');

	$annotations = json_decode((string) file_get_contents($artifactsDirectory . '/annotations.json'), true);
	assertTrue(is_array($annotations) && count($annotations) >= 1, 'compare should write GitHub annotations');
	assertTrue($annotations[0]['file'] === 'src/Foo.php', 'annotation should point at src/Foo.php');
	assertTrue($annotations[0]['annotation_level'] === 'failure', 'MAJOR annotation should use failure level');

	$suggest = runCli($binary, [
		'suggest',
		'--only-version',
		'--allow-detached',
		'--include-before=src',
		'--include-after=src',
		'--no-ansi',
	], $repositoryDirectory);
	assertTrue($suggest['code'] === 0, 'suggest should exit successfully: ' . $suggest['stderr'] . $suggest['stdout']);
	assertTrue($suggest['stdout'] === "2.0.0\n", 'suggest should report 2.0.0, got: ' . $suggest['stdout']);

	runGit(['tag', 'v2.0.0'], $repositoryDirectory);
	file_put_contents($repositoryDirectory . '/src/Foo.php', "<?php\nclass Foo { public function baz() { return 2; } }\n");
	runGit(['add', '.'], $repositoryDirectory);
	runGit(['commit', '-qm', 'patch change'], $repositoryDirectory);
	runGit(['tag', 'v2.0.1'], $repositoryDirectory);

	$history = runCli($binary, [
		'history',
		'--include-before=src',
		'--include-after=src',
		'--to-json=' . $artifactsDirectory . '/history.json',
		'--no-ansi',
	], $repositoryDirectory);
	assertTrue($history['code'] === 0, 'history should exit successfully: ' . $history['stderr'] . $history['stdout']);
	$historyRows = json_decode((string) file_get_contents($artifactsDirectory . '/history.json'), true);
	assertTrue(is_array($historyRows) && count($historyRows) === 2, 'history should report two tag pairs');
	assertTrue($historyRows[0]['initial_tag'] === 'v1.0.0' && $historyRows[0]['suggested_tag'] === '2.0.0', 'first history row should suggest 2.0.0');
	assertTrue($historyRows[1]['initial_tag'] === 'v2.0.0' && $historyRows[1]['suggested_tag'] === '2.0.1', 'second history row should suggest 2.0.1');

	$version = runCli($binary, ['--version'], $repositoryDirectory);
	assertTrue($version['code'] === 0 && trim($version['stdout']) !== '', '--version should print a version');

	$list = runCli($binary, ['list', '--no-ansi'], $repositoryDirectory);
	assertTrue($list['code'] === 0, 'list should exit successfully');
	assertContains('compare', $list['stdout'], 'list should include compare');
	assertContains('suggest', $list['stdout'], 'list should include suggest');
	assertContains('history', $list['stdout'], 'list should include history');

	$status = trim(runGit(['status', '--porcelain'], $repositoryDirectory));
	assertTrue($status === '', 'smoke test should leave the fixture working tree clean: ' . $status);
	$branch = trim(runGit(['branch', '--show-current'], $repositoryDirectory));
	assertTrue($branch === $initialBranch, 'smoke test should leave the fixture on its original branch: ' . $branch);

	echo "PHAR smoke test passed.\n";
} catch (Throwable $exception) {
	fwrite(STDERR, 'PHAR smoke test failed: ' . $exception->getMessage() . "\n");
	removeDirectory($baseDirectory);
	exit(1);
}

removeDirectory($baseDirectory);
