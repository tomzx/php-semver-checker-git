<?php

namespace PHPSemVerCheckerGit\Reporter;

use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\Wrapper\Filesystem;
use PHPSemVerChecker\Reporter\JsonReporter as BaseJsonReporter;

class JsonReporter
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
	 * @var \PHPSemVerChecker\Reporter\JsonReporter
	 */
	protected $baseJsonReporter;
	private $beforeHash;
	private $afterHash;
	/**
	 * @var \PHPSemVerCheckerGit\Reporter\LocationMapper|null
	 */
	private $locationMapper;

	/**
	 * @param \PHPSemVerChecker\Report\Report      $report
	 * @param string                               $path
	 * @param string                               $beforeHash
	 * @param string                               $afterHash
	 * @param \PHPSemVerChecker\Wrapper\Filesystem      $filesystem
	 * @param \PHPSemVerCheckerGit\Reporter\LocationMapper|null $locationMapper
	 */
	public function __construct(Report $report, $path, $beforeHash, $afterHash, ?Filesystem $filesystem = null, ?LocationMapper $locationMapper = null)
	{
		$this->report = $report;
		$this->path = $path;
		$this->beforeHash = $beforeHash;
		$this->afterHash = $afterHash;
		$this->filesystem = $filesystem ?: new Filesystem();
		$this->locationMapper = $locationMapper;
		$this->baseJsonReporter = new BaseJsonReporter($report, $path);
	}

	/**
	 * @return array
	 */
	public function getOutput()
	{
		$output = [];
		$output['before'] = $this->beforeHash;
		$output['after'] = $this->afterHash;
		$delta = $this->baseJsonReporter->getOutput();
		if ($this->locationMapper !== null) {
			foreach ($delta['changes'] as $context => $changes) {
				foreach ($changes as $index => $change) {
					if (isset($change['location'])) {
						$delta['changes'][$context][$index]['location'] = $this->locationMapper->resolve($change['location']);
					}
				}
			}
		}
		$output['delta'] = $delta;

		return $output;
	}

	public function output()
	{
		$this->filesystem->write($this->path, json_encode($this->getOutput(), JSON_PRETTY_PRINT));
	}
}
