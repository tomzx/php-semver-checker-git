<?php

namespace PHPSemVerCheckerGit\Repository;

use Gitter\Repository;
use Symfony\Component\Process\Process;

class WorkingTreeChanges
{
	/**
	 * @var string
	 */
	private $repositoryPath;

	/**
	 * @param \Gitter\Repository $repository
	 */
	public function __construct(Repository $repository)
	{
		$this->repositoryPath = $repository->getPath();
	}

	/**
	 * @param string $beforeCommit
	 * @return string[]
	 */
	public function getChangedFiles($beforeCommit)
	{
		$diff = $this->runGit(['diff', '--name-only', '-z', $beforeCommit])->getOutput();
		$untracked = $this->runGit(['ls-files', '--others', '--exclude-standard', '-z'])->getOutput();
		$files = array_merge($this->splitNull($diff), $this->splitNull($untracked));
		$files = array_values(array_unique($files));
		sort($files);
		return $files;
	}

	/**
	 * @param string $beforeCommit
	 * @param string $afterCommit
	 * @return string[]
	 */
	public function getChangedFilesBetween($beforeCommit, $afterCommit)
	{
		$diff = $this->runGit(['diff', '--name-only', '-z', '--no-renames', $beforeCommit, $afterCommit])->getOutput();
		$files = array_values(array_unique($this->splitNull($diff)));
		sort($files);
		return $files;
	}

	/**
	 * @param string   $commit
	 * @param string[] $files
	 * @param string   $destination
	 * @return void
	 */
	public function exportFilesFromCommit($commit, array $files, $destination)
	{
		foreach ($files as $file) {
			$process = new Process(array_merge(['git', '-C', $this->repositoryPath], ['show', $commit.':'.$file]));
			$process->run();
			if (!$process->isSuccessful()) {
				continue;
			}
			$target = rtrim($destination, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$file;
			$directory = dirname($target);
			if (!is_dir($directory)) {
				mkdir($directory, 0777, true);
			}
			file_put_contents($target, $process->getOutput());
		}
	}

	/**
	 * @param string[] $arguments
	 * @return \Symfony\Component\Process\Process
	 */
	private function runGit(array $arguments)
	{
		$process = new Process(array_merge(['git', '-C', $this->repositoryPath], $arguments));
		$process->mustRun();
		return $process;
	}

	/**
	 * @param string $output
	 * @return string[]
	 */
	private function splitNull($output)
	{
		if ($output === '') {
			return [];
		}
		return array_values(array_filter(explode("\0", $output), function ($value) {
			return $value !== '';
		}));
	}
}
