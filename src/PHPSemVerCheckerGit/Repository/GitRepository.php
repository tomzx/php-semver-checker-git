<?php

namespace PHPSemVerCheckerGit\Repository;

use RuntimeException;
use Symfony\Component\Process\Process;

class GitRepository
{
	/**
	 * @var string
	 */
	private $path;

	/**
	 * @param string $path
	 */
	public function __construct($path)
	{
		$resolvedPath = realpath($path);
		if ($resolvedPath === false) {
			throw new RuntimeException('There is no GIT repository at ' . $path);
		}
		$this->path = $resolvedPath;
		$process = $this->createProcess(['rev-parse', '--git-dir']);
		$process->run();
		if (!$process->isSuccessful()) {
			throw new RuntimeException('There is no GIT repository at ' . $path);
		}
	}

	/**
	 * @return string
	 */
	public function getPath()
	{
		return $this->path;
	}

	/**
	 * @param string[] $arguments
	 * @return string
	 */
	public function run(array $arguments)
	{
		$process = $this->createProcess($arguments);
		$process->mustRun();
		return $process->getOutput();
	}

	/**
	 * @param string $revision
	 * @return string
	 */
	public function revParse($revision)
	{
		return trim($this->run(['rev-parse', '--verify', $revision]));
	}

	/**
	 * @param string $reference
	 * @return string
	 */
	public function resolveCommit($reference)
	{
		return $this->revParse($reference . '^{commit}');
	}

	/**
	 * @return string|null
	 */
	public function getCurrentBranch()
	{
		$process = $this->createProcess(['symbolic-ref', '--quiet', '--short', 'HEAD']);
		$process->run();
		if (!$process->isSuccessful()) {
			return null;
		}
		$branch = trim($process->getOutput());
		return $branch === '' ? null : $branch;
	}

	/**
	 * @param string $reference
	 * @return void
	 */
	public function checkout($reference)
	{
		$this->run(['checkout', $reference]);
	}

	/**
	 * @return string[]
	 */
	public function getTags()
	{
		$output = $this->run(['tag', '--list']);
		return array_values(array_filter(explode("\n", trim($output)), function ($tag) {
			return $tag !== '';
		}));
	}

	/**
	 * @param string $before
	 * @param string $after
	 * @return string[]
	 */
	public function getModifiedFiles($before, $after)
	{
		$output = $this->run(['diff', '--name-only', '--no-renames', '-z', $before, $after]);
		if ($output === '') {
			return [];
		}
		return array_values(array_filter(explode("\0", $output), function ($file) {
			return $file !== '';
		}));
	}

	/**
	 * @param string[] $arguments
	 * @return \Symfony\Component\Process\Process
	 */
	private function createProcess(array $arguments)
	{
		return new Process(array_merge(['git', '-C', $this->path], $arguments));
	}
}
