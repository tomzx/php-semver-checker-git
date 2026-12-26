<?php

namespace PHPSemVerCheckerGit\SemanticVersioning;

use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;
use vierbergenlars\SemVer\version as SemanticVersion;

class VersionSuggester
{
	/**
	 * @param \PHPSemVerChecker\Report\Report $report
	 * @param \vierbergenlars\SemVer\version  $tag
	 * @return \vierbergenlars\SemVer\version
	 */
	public function suggest(Report $report, SemanticVersion $tag)
	{
		$newTag = new SemanticVersion($tag);
		$suggestedLevel = $report->getSuggestedLevel();
		if ($suggestedLevel === Level::NONE) {
			return $newTag;
		}
		if ($newTag->getPrerelease()) {
			$newTag->inc('prerelease');
			return $newTag;
		}
		if ($newTag->getMajor() < 1 && $suggestedLevel === Level::MAJOR) {
			$newTag->inc('minor');
			return $newTag;
		}
		$newTag->inc(strtolower(Level::toString($suggestedLevel)));
		return $newTag;
	}
}
