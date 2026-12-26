<?php

namespace PHPSemVerCheckerGit\Reporter;

use PHPSemVerChecker\Operation\Operation;
use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;
use PHPSemVerChecker\Wrapper\Filesystem;

class GithubAnnotationsReporter
{
	/**
	 * @var \PHPSemVerChecker\Report\Report
	 */
	protected $report;

	/**
	 * @var string
	 */
	protected $path;

	/**
	 * @var \PHPSemVerChecker\Wrapper\Filesystem
	 */
	protected $filesystem;

	/**
	 * @var \PHPSemVerCheckerGit\Reporter\LocationMapper
	 */
	protected $locationMapper;

	/**
	 * @param \PHPSemVerChecker\Report\Report             $report
	 * @param string                                      $path
	 * @param \PHPSemVerCheckerGit\Reporter\LocationMapper $locationMapper
	 * @param \PHPSemVerChecker\Wrapper\Filesystem|null   $filesystem
	 */
	public function __construct(Report $report, $path, LocationMapper $locationMapper, ?Filesystem $filesystem = null)
	{
		$this->report = $report;
		$this->path = $path;
		$this->locationMapper = $locationMapper;
		$this->filesystem = $filesystem ?: new Filesystem();
	}

	/**
	 * @return array
	 */
	public function getOutput()
	{
		$annotations = [];
		$differences = $this->report->getDifferences();
		foreach (['class', 'enum', 'function', 'interface', 'trait'] as $context) {
			foreach (Level::asList('desc') as $level) {
				foreach ($differences[$context][$level] as $operation) {
					$annotations[] = [
						'file' => $this->locationMapper->toRelative($operation->getLocation()),
						'line' => max(1, (int)$operation->getLine()),
						'title' => 'Semantic versioning ' . Level::toString($level) . ' (' . $operation->getCode() . ')',
						'message' => $this->formatMessage($operation),
						'annotation_level' => $this->annotationLevel($level),
					];
				}
			}
		}
		return $annotations;
	}

	/**
	 * @return void
	 */
	public function output()
	{
		$this->filesystem->write(
			$this->path,
			json_encode($this->getOutput(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
		);
	}

	/**
	 * @param \PHPSemVerChecker\Operation\Operation $operation
	 * @return string
	 */
	private function formatMessage(Operation $operation)
	{
		$message = $operation->getReason();
		$target = $operation->getTarget();
		if ($target !== '') {
			$message .= ' (' . $target . ')';
		}
		return $message;
	}

	/**
	 * @param int $level
	 * @return string
	 */
	private function annotationLevel($level)
	{
		if ($level === Level::MAJOR) {
			return 'failure';
		}
		if ($level === Level::MINOR) {
			return 'warning';
		}
		return 'notice';
	}
}
