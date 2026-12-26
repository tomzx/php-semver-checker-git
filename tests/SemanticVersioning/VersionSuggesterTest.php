<?php

namespace PHPSemVerCheckerGit\Tests\SemanticVersioning;

use PHPSemVerChecker\Report\Report;
use PHPSemVerChecker\SemanticVersioning\Level;
use PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion;
use PHPSemVerCheckerGit\SemanticVersioning\VersionSuggester;
use PHPUnit\Framework\TestCase;

class VersionSuggesterTest extends TestCase
{
	public function testSuggestDoesNotMutateTheProvidedTag(): void
	{
		$tag = new SemanticVersion('1.2.3');
		$report = $this->createMock(Report::class);
		$report->method('getSuggestedLevel')->willReturn(Level::MINOR);

		$suggested = (new VersionSuggester())->suggest($report, $tag);

		$this->assertSame('1.2.3', $tag->getVersion());
		$this->assertSame('1.3.0', $suggested->getVersion());
	}

	public function testSuggestIncrementsPrereleaseRegardlessOfLevel(): void
	{
		$report = $this->createMock(Report::class);
		$report->method('getSuggestedLevel')->willReturn(Level::MAJOR);

		$suggested = (new VersionSuggester())->suggest($report, new SemanticVersion('1.0.0-beta.1'));

		$this->assertSame('1.0.0-beta.2', $suggested->getVersion());
	}

	public function testSuggestReturnsSameVersionForNoChanges(): void
	{
		$report = $this->createMock(Report::class);
		$report->method('getSuggestedLevel')->willReturn(Level::NONE);

		$suggested = (new VersionSuggester())->suggest($report, new SemanticVersion('1.0.0'));

		$this->assertSame('1.0.0', $suggested->getVersion());
	}
}
