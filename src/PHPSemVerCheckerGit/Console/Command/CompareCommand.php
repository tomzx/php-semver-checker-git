<?php

namespace PHPSemVerCheckerGit\Console\Command;

use Gitter\Client;
use InvalidArgumentException;
use PHPSemVerChecker\Analyzer\Analyzer;
use PHPSemVerChecker\Finder\Finder;
use PHPSemVerChecker\Scanner\Scanner;
use PHPSemVerCheckerGit\Filter\SourceFilter;
use PHPSemVerCheckerGit\Reporter\GithubAnnotationsReporter;
use PHPSemVerCheckerGit\Reporter\JsonReporter;
use PHPSemVerCheckerGit\Reporter\LocationMapper;
use PHPSemVerCheckerGit\Reporter\PathAwareReporter;
use PHPSemVerCheckerGit\Repository\CommitResolver;
use PHPSemVerCheckerGit\Repository\WorkingTreeChanges;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CompareCommand extends BaseCommand {
	protected function configure()
	{
		$this
			->setName('compare')
			->setDescription('Compare a set of files to determine what semantic versioning change needs to be done')
			->setDefinition([
				new InputArgument('before', InputArgument::OPTIONAL, 'A branch/tag/commit to check'),
				new InputArgument('after', InputArgument::OPTIONAL, 'A branch/tag/commit to against'),
				new InputOption('include-before', null,  InputOption::VALUE_OPTIONAL, 'List of paths to include <info>(comma separated)</info>'),
				new InputOption('include-after', null, InputOption::VALUE_OPTIONAL, 'List of paths to include <info>(comma separated)</info>'),
				new InputOption('exclude-before', null,  InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
				new InputOption('exclude-after', null, InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
				new InputOption('config', null, InputOption::VALUE_REQUIRED, 'A configuration file to configure php-semver-checker-git'),
				new InputOption('to-json', null, InputOption::VALUE_REQUIRED, 'Output the result to a JSON file'),
				new InputOption('to-github-annotations', null, InputOption::VALUE_REQUIRED, 'Output GitHub annotations to a JSON file'),
				new InputOption('uncommitted', null, InputOption::VALUE_NONE, 'Compare uncommitted changes against the before revision (HEAD by default)')
			]);
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$startTime = microtime(true);

		$targetDirectory = getcwd();
		$uncommitted = (bool)$this->config->get('uncommitted');
		$commitBefore = $this->config->get('before');
		$commitAfter = $this->config->get('after');

		if ($uncommitted) {
			if ($commitAfter !== null && $commitAfter !== '') {
				throw new InvalidArgumentException('The after argument cannot be used with --uncommitted.');
			}
			$commitBefore = $commitBefore ?: 'HEAD';
		} elseif ($commitBefore === null || $commitAfter === null) {
			throw new InvalidArgumentException('The before and after arguments are required unless --uncommitted is used.');
		}

		$includeBefore = $this->config->get('include-before');
		$excludeBefore = $this->config->get('exclude-before');

		$includeAfter = $this->config->get('include-after');
		$excludeAfter = $this->config->get('exclude-after');

		$finder = new Finder();
		$sourceFilter = new SourceFilter();
		$beforeScanner = new Scanner();
		$afterScanner = new Scanner();

		$client = new Client();

		$repository = $client->getRepository($targetDirectory);

		$commitResolver = new CommitResolver();
		$commitBeforeHash = $commitResolver->resolve($repository, $commitBefore);
		$locationMapper = new LocationMapper($targetDirectory);
		$temporaryDirectory = null;
		$commitAfterHash = 'WORKTREE';

		if ($uncommitted) {
			$workingTreeChanges = new WorkingTreeChanges($repository);
			$modifiedFiles = $this->filterPhpFiles($workingTreeChanges->getChangedFiles($commitBeforeHash));
			$temporaryDirectory = sys_get_temp_dir().'/php-semver-checker-git-'.bin2hex(random_bytes(8));
			if (!mkdir($temporaryDirectory, 0777, true) && !is_dir($temporaryDirectory)) {
				throw new \RuntimeException('Could not create temporary directory: ' . $temporaryDirectory);
			}
			$workingTreeChanges->exportFilesFromCommit($commitBeforeHash, $modifiedFiles, $temporaryDirectory);
			$locationMapper = new LocationMapper($targetDirectory, [$temporaryDirectory => $targetDirectory]);

			$sourceBefore = $finder->findFromString($temporaryDirectory, $includeBefore, $excludeBefore);
			$sourceBeforeMatchedCount = count($sourceBefore);
			$temporaryModifiedFiles = array_map(function ($file) use ($temporaryDirectory) {
				return $temporaryDirectory . DIRECTORY_SEPARATOR . $file;
			}, $modifiedFiles);
			$sourceBefore = $sourceFilter->filter($sourceBefore, $temporaryModifiedFiles);
			$this->scanFiles($beforeScanner, $sourceBefore, $output);

			$sourceAfter = $finder->findFromString($targetDirectory, $includeAfter, $excludeAfter);
			$sourceAfterMatchedCount = count($sourceAfter);
			$sourceAfter = $sourceFilter->filter($sourceAfter, $modifiedFiles);
			$this->scanFiles($afterScanner, $sourceAfter, $output);

			$this->removeDirectory($temporaryDirectory);
			$temporaryDirectory = null;
		} else {
			$commitAfterHash = $commitResolver->resolve($repository, $commitAfter);
			$modifiedFiles = $repository->getModifiedFiles($commitBeforeHash, $commitAfterHash);
			$modifiedFiles = $this->filterPhpFiles($modifiedFiles);

			$initialBranch = $repository->getCurrentBranch();
			$initialHead = trim($repository->getClient()->run($repository, 'rev-parse --verify HEAD'));

			$repository->checkout($commitBeforeHash);
			$sourceBefore = $finder->findFromString($targetDirectory, $includeBefore, $excludeBefore);
			$sourceBeforeMatchedCount = count($sourceBefore);
			$sourceBefore = $sourceFilter->filter($sourceBefore, $modifiedFiles);
			$this->scanFiles($beforeScanner, $sourceBefore, $output);

			$repository->checkout($commitAfterHash);
			$sourceAfter = $finder->findFromString($targetDirectory, $includeAfter, $excludeAfter);
			$sourceAfterMatchedCount = count($sourceAfter);
			$sourceAfter = $sourceFilter->filter($sourceAfter, $modifiedFiles);
			$this->scanFiles($afterScanner, $sourceAfter, $output);

			$repository->checkout($initialBranch ?: $initialHead);
		}

		$registryBefore = $beforeScanner->getRegistry();
		$registryAfter = $afterScanner->getRegistry();

		$analyzer = new Analyzer();
		$report = $analyzer->analyze($registryBefore, $registryAfter);

		$reporter = new PathAwareReporter($report, $locationMapper);
		$reporter->setFullPath(true);
		$reporter->output($output);

		$toJson = $this->config->get('to-json');
		if ($toJson) {
			$jsonReporter = new JsonReporter($report, $toJson, $commitBeforeHash, $commitAfterHash, null, $locationMapper);
			$jsonReporter->output();
		}

		$toGithubAnnotations = $this->config->get('to-github-annotations');
		if ($toGithubAnnotations) {
			$annotationsReporter = new GithubAnnotationsReporter($report, $toGithubAnnotations, $locationMapper);
			$annotationsReporter->output();
		}

		$duration = microtime(true) - $startTime;
		$output->writeln('');
		$output->writeln('[Scanned files] Before: ' . count($sourceBefore) . ' ('.$sourceBeforeMatchedCount.' unfiltered), After: ' . count($sourceAfter) . ' ('.$sourceAfterMatchedCount.' unfiltered)');
		$output->writeln('Time: ' . round($duration, 3) . ' seconds, Memory: ' . round(memory_get_peak_usage() / 1024 / 1024, 3) . ' MB');

		return 0;
	}

	/**
	 * @param \PHPSemVerChecker\Scanner\Scanner $scanner
	 * @param string[]                          $files
	 * @param \Symfony\Component\Console\Output\OutputInterface $output
	 * @return void
	 */
	private function scanFiles(Scanner $scanner, array $files, OutputInterface $output)
	{
		$progress = new ProgressBar($output, count($files));
		foreach ($files as $file) {
			$scanner->scan($file);
			$progress->advance();
		}
		$progress->clear();
	}

	/**
	 * @param string[] $files
	 * @return string[]
	 */
	private function filterPhpFiles(array $files)
	{
		return array_values(array_filter($files, function ($file) {
			return is_string($file) && substr($file, -4) === '.php';
		}));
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
