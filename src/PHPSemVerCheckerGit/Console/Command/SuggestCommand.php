<?php

namespace PHPSemVerCheckerGit\Console\Command;

use PHPSemVerChecker\Analyzer\Analyzer;
use PHPSemVerChecker\Finder\Finder;
use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\Reporter\Reporter;
use PHPSemVerCheckerGit\Filter\SourceFilter;
use PHPSemVerCheckerGit\Repository\CommitResolver;
use PHPSemVerCheckerGit\Repository\GitRepository;
use PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion;
use PHPSemVerCheckerGit\SemanticVersioning\VersionSuggester;
use PHPSemVerCheckerGit\SourceFileProcessor;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

class SuggestCommand extends BaseCommand
{
	/**
	 * @return void
	 */
	protected function configure()
	{
		$this->setName('suggest')->setDescription('Compare a semantic versioned tag against a commit and provide a semantic version suggestion')->setDefinition([
			new InputOption('include-before', null, InputOption::VALUE_REQUIRED, 'List of paths to include <info>(comma separated)</info>'),
			new InputOption('include-after', null, InputOption::VALUE_REQUIRED, 'List of paths to include <info>(comma separated)</info>'),
			new InputOption('exclude-before', null, InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
			new InputOption('exclude-after', null, InputOption::VALUE_REQUIRED, 'List of paths to exclude <info>(comma separated)</info>'),
			new InputOption('tag', 't', InputOption::VALUE_REQUIRED, 'A tag to test against (latest by default)'),
			new InputOption('against', 'a', InputOption::VALUE_REQUIRED, 'What to test against the tag (HEAD by default)'),
			new InputOption('allow-detached', 'd', InputOption::VALUE_NONE, 'Allow suggest to start from a detached HEAD'),
			new InputOption('details', null, InputOption::VALUE_NONE, 'Report the changes on which the suggestion is based'),
			new InputOption('only-version', null, InputOption::VALUE_NONE, 'Output only the suggested semantic version'),
			new InputOption('config', null, InputOption::VALUE_REQUIRED, 'A configuration file to configure php-semver-checker-git'),
		]);
	}

	/**
	 * @param string $directory
	 * @return \PHPSemVerCheckerGit\Repository\GitRepository
	 */
	private function getRepository($directory)
	{
		return new GitRepository($directory);
	}

	/**
	 * @param \Symfony\Component\Console\Input\InputInterface   $input
	 * @param \Symfony\Component\Console\Output\OutputInterface $output
	 * @return int
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$startTime = microtime(true);

		$targetDirectory = getcwd();
		$against = $this->config->get('against') ?: 'HEAD';
		$onlyVersion = (bool)$this->config->get('only-version');
		$errorOutput = $onlyVersion && $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

		$repository = $this->getRepository($targetDirectory);

		$tag = $this->getInitialTag($repository);

		if ($tag === null) {
			$errorOutput->writeln('<error>No tags to suggest against</error>');
			return 1;
		}

		if ( ! $this->config->get('allow-detached') && ! $repository->getCurrentBranch()) {
			$errorOutput->writeln('<error>You are on a detached HEAD, aborting.</error>');
			$errorOutput->writeln('<info>If you still wish to run against a detached HEAD, use --allow-detached.</info>');
			return -1;
		}

		$commitResolver = new CommitResolver();
		$tagHash = $commitResolver->resolve($repository, $tag);
		$againstHash = $commitResolver->resolve($repository, $against);

		$compareTag = $tag;
		$compareTagHash = $tagHash;
		if ($tagHash === $againstHash) {
			$previousTag = $this->findPreviousTag($repository, $tag);
			if ($previousTag !== null) {
				$compareTag = $previousTag;
				$compareTagHash = $commitResolver->resolve($repository, $compareTag);
			}
		}

		$initialBranch = $repository->getCurrentBranch();
		$initialHead = $repository->revParse('HEAD');

		if ( ! $onlyVersion) {
			$output->writeln('<info>Testing ' . $against . ' against tag: ' . $compareTag . '</info>');
		}

		try {
			$sourceFileProcessor = new SourceFileProcessor(
				new SourceFilter(),
				$repository,
				$onlyVersion ? new NullOutput() : $output,
				new Finder(),
				$targetDirectory,
				$repository->getModifiedFiles($compareTagHash, $againstHash)
			);

			$after = $sourceFileProcessor->processFileList(
				$againstHash,
				$this->config->get('include-after'),
				$this->config->get('exclude-after')
			);
			$before = $sourceFileProcessor->processFileList(
				$compareTagHash,
				$this->config->get('include-before'),
				$this->config->get('exclude-before')
			);
		} finally {
			// Reset repository to initial branch
			$repository->checkout($initialBranch ?: $initialHead);
		}

		$analyzer = new Analyzer();
		$report = $analyzer->analyze($before->getScanner()->getRegistry(), $after->getScanner()->getRegistry());

		$tag = new SemanticVersion($tag);
		$newTag = $this->getNextTag($report, $tag);

		if ($onlyVersion) {
			$output->writeln($newTag->getVersion());
			return 0;
		}

		$output->write(
			[
				'',
				'<info>Initial semantic version: ' . $tag . '</info>',
				'<info>Suggested semantic version: ' . $newTag . '</info>',
			],
			true
		);

		if ($this->config->get('details')) {
			$reporter = new Reporter($report);
			$reporter->output($output);
		}

		$duration = microtime(true) - $startTime;
		$output->write(
			[
				'',
				'[Scanned files] Before: ' . $before->getFilteredCount() . ' (' . $before->getUnfilteredCount() . ' unfiltered), After: ' . $after->getFilteredCount() . ' (' . $after->getUnfilteredCount() . '  unfiltered)',
				'Time: ' . round($duration, 3) . ' seconds, Memory: ' . round(memory_get_peak_usage() / 1024 / 1024, 3) . ' MB',
			],
			true
		);
		return 0;
	}

	/**
	 * @param \PHPSemVerChecker\Report\Report $report
	 * @param \PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion  $tag
	 * @return \PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion
	 */
	private function getNextTag(Report $report, SemanticVersion $tag)
	{
		return (new VersionSuggester())->suggest($report, $tag);
	}

	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 * @param string              $tag
	 * @return string|null
	 */
	protected function findPreviousTag(GitRepository $repository, $tag)
	{
		$tags = $this->filterTags((array)$repository->getTags());
		usort($tags, function ($left, $right) {
			return SemanticVersion::compare($left, $right);
		});

		$previousTag = null;
		foreach ($tags as $candidate) {
			if (SemanticVersion::eq($candidate, $tag)) {
				return $previousTag;
			}
			$previousTag = $candidate;
		}

		return null;
	}

	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 * @return null|string
	 */
	private function getInitialTag(GitRepository $repository)
	{
		$tag = $this->config->get('tag');
		if ($tag === null) {
			return $this->findLatestTag($repository);
		}
		return $this->findTag($repository, $tag);
	}

	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 * @return string|null
	 */
	protected function findLatestTag(GitRepository $repository)
	{
		return $this->findTag($repository, '*');
	}

	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 * @param string             $tag
	 * @return string|null
	 */
	protected function findTag(GitRepository $repository, $tag)
	{
		$tags = $this->filterTags((array)$repository->getTags());

		try {
			return SemanticVersion::maxSatisfying($tags, $tag);
		} catch (\InvalidArgumentException $e) {
			return null;
		}
	}

	/**
	 * @param array $tags
	 * @return array
	 */
	private function filterTags(array $tags)
	{
		$filteredTags = [];
		foreach ($tags as $tag) {
			if (SemanticVersion::isValid($tag)) {
				$filteredTags[] = $tag;
			}
		}
		return $filteredTags;
	}
}
