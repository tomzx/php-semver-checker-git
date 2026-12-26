<?php

namespace PHPSemVerCheckerGit\SemanticVersioning;

use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;

class VersionSuggester
{
	/**
	 * @param \PHPSemVerChecker\Report\Report $report
	 * @param \PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion  $tag
	 * @return \PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion
	 */
	public function suggest(Report $report, SemanticVersion $tag)
	{
		$newTag = new SemanticVersion($tag);
		$suggestedLevel = $report->getSuggestedLevel();
		if ($suggestedLevel === Level::NONE) {
			return $newTag;
		}
		if ($newTag->hasPrerelease()) {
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
