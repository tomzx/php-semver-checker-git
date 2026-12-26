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

		$changes = new WorkingTreeChanges($repository);
		$finder = new Finder();
		$sourceFilter = new SourceFilter();
		$suggester = new VersionSuggester();
		$rows = [];

		$includeBefore = $this->config->get('include-before');
		$excludeBefore = $this->config->get('exclude-before');
		$includeAfter = $this->config->get('include-after');
		$excludeAfter = $this->config->get('exclude-after');

		for ($index = 1; $index < count($tags); $index++) {
			$initialTag = $tags[$index - 1];
			$finalTag = $tags[$index];
			$report = $this->analyzeTagPair(
				$changes,
				$finder,
				$sourceFilter,
				$initialTag,
				$finalTag,
				$includeBefore,
				$excludeBefore,
				$includeAfter,
				$excludeAfter
			);
			$suggestedTag = $suggester->suggest($report, new SemanticVersion($initialTag));
			$suggestedVersion = $suggestedTag->getVersion();
			$rows[] = [
				'initial_tag' => $initialTag,
				'final_tag' => $finalTag,
				'suggested_tag' => $suggestedVersion,
				'matches' => $this->isSameVersion($suggestedTag, $finalTag),
			];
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
