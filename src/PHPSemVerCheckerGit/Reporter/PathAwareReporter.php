<?php

namespace PHPSemVerCheckerGit\Reporter;

use PHPSemVerChecker\Operation\Operation;
use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\Reporter\Reporter as BaseReporter;

class PathAwareReporter extends BaseReporter
{
	/**
	 * @var \PHPSemVerCheckerGit\Reporter\LocationMapper
	 */
	private $locationMapper;

	/**
	 * @param \PHPSemVerChecker\Report\Report            $report
	 * @param \PHPSemVerCheckerGit\Reporter\LocationMapper $locationMapper
	 */
	public function __construct(Report $report, LocationMapper $locationMapper)
	{
		parent::__construct($report);
		$this->locationMapper = $locationMapper;
	}

	/**
	 * @param \PHPSemVerChecker\Operation\Operation $operation
	 * @return string
	 */
	protected function getLocation(Operation $operation): string
	{
		$location = $this->locationMapper->resolve($operation->getLocation());
		if (!$this->fullPath) {
			$location = str_replace($this->cwd . DIRECTORY_SEPARATOR, '', $location);
		}
		return $location . ':' . $operation->getLine();
	}
}
