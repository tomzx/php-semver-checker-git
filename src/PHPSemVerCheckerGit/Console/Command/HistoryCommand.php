<?php

namespace PHPSemVerCheckerGit\Console\Command;

use Gitter\Client;
use Gitter\Repository;
use PHPSemVerChecker\Analyzer\Analyzer;
use PHPSemVerChecker\Finder\Finder;
use PHPSemVerChecker\Scanner\Scanner;
use PHPSemVerCheckerGit\Filter\SourceFilter;
use PHPSemVerCheckerGit\Repository\WorkingTreeChanges;
use PHPSemVerCheckerGit\SemanticVersioning\VersionSuggester;
use RuntimeException;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use vierbergenlars\SemVer\SemVerException as SemanticVersionException;
use vierbergenlars\SemVer\version as SemanticVersion;

class HistoryCommand extends BaseCommand
{
	/**
	 * @return void
	 */
	protected function configure()
	{
		$this->setName('history')->setDescription('Compare consecutive semantic version tags and report the suggested next version')->setDefinition([
			new InputOption('include-before', null, InputOption::VALUE_REQUIRED, 'List of paths to include <info>(comma separated)</info>'),
			new InputOption('include-after', null, InputOption::VALUE_REQUIRED, 'List of paths to include <info>(comma separated)</info>'),
			new InputOption('exclude-before', null, InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
			new InputOption('exclude-after', null, InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
			new InputOption('to-json', null, InputOption::VALUE_REQUIRED, 'Output the history to a JSON file'),
			new InputOption('jobs', 'j', InputOption::VALUE_REQUIRED, 'Number of tag pairs to analyze in parallel (default: 1)', 1),
			new InputOption('config', null, InputOption::VALUE_REQUIRED, 'A configuration file to configure php-semver-checker-git'),
		]);
	}

	/**
	 * @param \Symfony\Component\Console\Input\InputInterface   $input
	 * @param \Symfony\Component\Console\Output\OutputInterface $output
	 * @return int
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$repository = (new Client())->getRepository(getcwd());
		$tags = $this->getSemanticTags($repository);
		if (count($tags) < 2) {
			$output->writeln('<error>At least two semantic version tags are required.</error>');
			return 1;
		}

		$includeBefore = $this->config->get('include-before');
		$excludeBefore = $this->config->get('exclude-before');
		$includeAfter = $this->config->get('include-after');
		$excludeAfter = $this->config->get('exclude-after');

		$jobs = max(1, (int)($this->config->get('jobs') ?: 1));
		if ($jobs > 1 && function_exists('pcntl_fork') && count($tags) > 2) {
			$rows = $this->analyzeTagPairsInParallel($repository, $tags, $jobs, $includeBefore, $excludeBefore, $includeAfter, $excludeAfter);
		} else {
			$rows = [];
			for ($index = 1; $index < count($tags); $index++) {
				$rows[] = $this->analyzeTagPairRow(
					$repository,
					$tags[$index - 1],
					$tags[$index],
					$includeBefore,
					$excludeBefore,
					$includeAfter,
					$excludeAfter
				);
			}
		}

		$toJson = $this->config->get('to-json');
		if ($toJson) {
			file_put_contents($toJson, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
		}

		$table = new Table($output);
		$table->setHeaders(['Initial tag', 'Final tag', 'Suggested tag', 'Match']);
		foreach ($rows as $row) {
			$table->addRow([
				$row['initial_tag'],
				$row['final_tag'],
				$row['suggested_tag'],
				$row['matches'] ? 'yes' : 'no',
			]);
		}
		$table->render();

		return 0;
	}

	/**
	 * @param \Gitter\Repository $repository
	 * @param string             $initialTag
	 * @param string             $finalTag
	 * @param string|null        $includeBefore
	 * @param string|null        $excludeBefore
	 * @param string|null        $includeAfter
	 * @param string|null        $excludeAfter
	 * @return array
	 */
	private function analyzeTagPairRow(Repository $repository, $initialTag, $finalTag, $includeBefore, $excludeBefore, $includeAfter, $excludeAfter)
	{
		$report = $this->analyzeTagPair(
			new WorkingTreeChanges($repository),
			new Finder(),
			new SourceFilter(),
			$initialTag,
			$finalTag,
			$includeBefore,
			$excludeBefore,
			$includeAfter,
			$excludeAfter
		);
		$suggestedTag = (new VersionSuggester())->suggest($report, new SemanticVersion($initialTag));
		$row = [
			'initial_tag' => $initialTag,
			'final_tag' => $finalTag,
			'suggested_tag' => $suggestedTag->getVersion(),
			'matches' => $this->isSameVersion($suggestedTag, $finalTag),
		];
		unset($report, $suggestedTag);
		gc_collect_cycles();
		return $row;
	}

	/**
	 * @param \Gitter\Repository $repository
	 * @param string[]           $tags
	 * @param int                $jobs
	 * @param string|null        $includeBefore
	 * @param string|null        $excludeBefore
	 * @param string|null        $includeAfter
	 * @param string|null        $excludeAfter
	 * @return array
	 */
	private function analyzeTagPairsInParallel(Repository $repository, array $tags, $jobs, $includeBefore, $excludeBefore, $includeAfter, $excludeAfter)
	{
		$resultDirectory = $this->createTemporaryDirectory();
		$totalPairs = count($tags) - 1;
		$running = 0;
		$nextPair = 1;
		try {
			while ($nextPair <= $totalPairs || $running > 0) {
				while ($nextPair <= $totalPairs && $running < $jobs) {
					$pair = $nextPair;
					$pid = pcntl_fork();
					if ($pid === -1) {
						throw new RuntimeException('Could not fork worker process.');
					}
					if ($pid === 0) {
						try {
							$row = $this->analyzeTagPairRow(
								$repository,
								$tags[$pair - 1],
								$tags[$pair],
								$includeBefore,
								$excludeBefore,
								$includeAfter,
								$excludeAfter
							);
							file_put_contents($resultDirectory.'/'.$pair.'.json', json_encode($row));
							exit(0);
						} catch (\Throwable $e) {
							file_put_contents($resultDirectory.'/'.$pair.'.error', $e->getMessage());
							exit(1);
						}
					}
					$running++;
					$nextPair++;
				}
				if ($running > 0) {
					$pid = pcntl_wait($status);
					if ($pid > 0) {
						$running--;
					}
				}
			}

			$rows = [];
			for ($pair = 1; $pair <= $totalPairs; $pair++) {
				$errorFile = $resultDirectory.'/'.$pair.'.error';
				if (is_file($errorFile)) {
					throw new RuntimeException(sprintf('Tag pair %d analysis failed: %s', $pair, file_get_contents($errorFile)));
				}
				$resultFile = $resultDirectory.'/'.$pair.'.json';
				if (!is_file($resultFile)) {
					throw new RuntimeException(sprintf('Tag pair %d analysis returned no result.', $pair));
				}
				$rows[] = json_decode(file_get_contents($resultFile), true);
			}
			return $rows;
		} finally {
			$this->removeDirectory($resultDirectory);
		}
	}

	/**
	 * @param \PHPSemVerCheckerGit\Repository\WorkingTreeChanges $changes
	 * @param \PHPSemVerChecker\Finder\Finder                    $finder
	 * @param \PHPSemVerCheckerGit\Filter\SourceFilter           $sourceFilter
	 * @param string                                             $initialTag
	 * @param string                                             $finalTag
	 * @param string|null                                        $includeBefore
	 * @param string|null                                        $excludeBefore
	 * @param string|null                                        $includeAfter
	 * @param string|null                                        $excludeAfter
	 * @return \PHPSemVerChecker\Report\Report
	 */
	private function analyzeTagPair(
		WorkingTreeChanges $changes,
		Finder $finder,
		SourceFilter $sourceFilter,
		$initialTag,
		$finalTag,
		$includeBefore,
		$excludeBefore,
		$includeAfter,
		$excludeAfter
	) {
		$modifiedFiles = array_values(array_filter(
			$changes->getChangedFilesBetween($initialTag, $finalTag),
			function ($file) {
				return is_string($file) && substr($file, -4) === '.php';
			}
		));

		$beforeDirectory = $this->createTemporaryDirectory();
		$afterDirectory = $this->createTemporaryDirectory();
		try {
			$changes->exportFilesFromCommit($initialTag, $modifiedFiles, $beforeDirectory);
			$changes->exportFilesFromCommit($finalTag, $modifiedFiles, $afterDirectory);

			$beforeScanner = new Scanner();
			$beforeFiles = $finder->findFromString($beforeDirectory, $includeBefore, $excludeBefore);
			$beforeFiles = $sourceFilter->filter($beforeFiles, $this->prefixFiles($modifiedFiles, $beforeDirectory));
			foreach ($beforeFiles as $file) {
				$beforeScanner->scan($file);
			}

			$afterScanner = new Scanner();
			$afterFiles = $finder->findFromString($afterDirectory, $includeAfter, $excludeAfter);
			$afterFiles = $sourceFilter->filter($afterFiles, $this->prefixFiles($modifiedFiles, $afterDirectory));
			foreach ($afterFiles as $file) {
				$afterScanner->scan($file);
			}
		} finally {
			$this->removeDirectory($beforeDirectory);
			$this->removeDirectory($afterDirectory);
		}

		$analyzer = new Analyzer();
		return $analyzer->analyze($beforeScanner->getRegistry(), $afterScanner->getRegistry());
	}

	/**
	 * @param \Gitter\Repository $repository
	 * @return string[]
	 */
	private function getSemanticTags(Repository $repository)
	{
		$tags = [];
		foreach ((array)$repository->getTags() as $tag) {
			try {
				new SemanticVersion($tag);
				$tags[] = $tag;
			} catch (SemanticVersionException $e) {
				continue;
			}
		}
		usort($tags, function ($left, $right) {
			return version_compare(ltrim($left, 'vV'), ltrim($right, 'vV'));
		});
		return array_values($tags);
	}

	/**
	 * @param \vierbergenlars\SemVer\version $suggestedTag
	 * @param string                         $finalTag
	 * @return bool
	 */
	private function isSameVersion(SemanticVersion $suggestedTag, $finalTag)
	{
		try {
			return SemanticVersion::eq($suggestedTag, $finalTag);
		} catch (RuntimeException $e) {
			return false;
		}
	}

	/**
	 * @param string[] $files
	 * @param string   $directory
	 * @return string[]
	 */
	private function prefixFiles(array $files, $directory)
	{
		return array_map(function ($file) use ($directory) {
			return $directory . DIRECTORY_SEPARATOR . $file;
		}, $files);
	}

	/**
	 * @return string
	 */
	private function createTemporaryDirectory()
	{
		$directory = sys_get_temp_dir().'/php-semver-checker-git-'.bin2hex(random_bytes(8));
		if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
			throw new RuntimeException('Could not create temporary directory: ' . $directory);
		}
		return $directory;
	}

	/**
	 * @param string $directory
	 * @return void
	 */
	private function removeDirectory($directory)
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
