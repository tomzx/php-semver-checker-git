<?php

namespace PHPSemVerCheckerGit\Repository;

use Symfony\Component\Process\Process;

class WorkingTreeChanges
{
	/**
	 * @var string
	 */
	private $repositoryPath;

	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 */
	public function __construct(GitRepository $repository)
	{
		$this->repositoryPath = $repository->getPath();
	}

	/**
	 * @param string $beforeCommit
	 * @return string[]
	 */
	public function getChangedFiles($beforeCommit)
	{
		$diff = $this->runGit(['diff', '--name-only', '--no-renames', '-z', $beforeCommit])->getOutput();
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
		if ($files === []) {
			return;
		}

		$requests = [];
		foreach ($files as $file) {
			$requests[] = $commit.':'.$file;
		}
		$process = new Process(array_merge(['git', '-C', $this->repositoryPath], ['cat-file', '--batch']));
		$process->setInput(implode("\n", $requests)."\n");
		$process->mustRun();
		$output = $process->getOutput();

		$offset = 0;
		foreach ($files as $file) {
			$headerEnd = strpos($output, "\n", $offset);
			if ($headerEnd === false) {
				break;
			}
			$header = substr($output, $offset, $headerEnd - $offset);
			$offset = $headerEnd + 1;
			if (str_ends_with($header, ' missing') || str_ends_with($header, ' ambiguous')) {
				continue;
			}
			$headerParts = explode(' ', $header);
			$size = (int)end($headerParts);
			$content = substr($output, $offset, $size);
			$offset += $size + 1;
			$target = rtrim($destination, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$file;
			$directory = dirname($target);
			if (!is_dir($directory)) {
				mkdir($directory, 0777, true);
			}
			file_put_contents($target, $content);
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
