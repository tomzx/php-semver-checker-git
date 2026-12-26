<?php

namespace PHPSemVerCheckerGit\Tests\Release;

use PHPSemVerCheckerGit\Release\Changelog;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/../../scripts/Changelog.php';

class ChangelogTest extends TestCase
{
	private const CHANGELOG = <<<'MD'
# Changelog

This project follows [Semantic Versioning 2.0.0](http://semver.org/).

## <a name="unreleased"></a>Unreleased
### Added
* New feature

### Fixed
* Bug fix

## <a name="v0.8.1"></a>v0.8.1 (2021-12-30)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.8.0...v0.8.1)
### Added
* Previous feature

## <a name="v0.8.0"></a>v0.8.0 (2020-12-17)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.7.1...v0.8.0)
### Changed
* Previous change
MD;

	public function testPrepareRelease()
	{
		$result = Changelog::prepareRelease(
			self::CHANGELOG."\n",
			'v0.9.0',
			'v0.8.1',
			'2026-12-26',
			'https://github.com/tomzx/php-semver-checker-git'
		);

		$expected = <<<'MD'
# Changelog

This project follows [Semantic Versioning 2.0.0](http://semver.org/).

## <a name="unreleased"></a>Unreleased

## <a name="v0.9.0"></a>v0.9.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.8.1...v0.9.0)
### Added
* New feature

### Fixed
* Bug fix

## <a name="v0.8.1"></a>v0.8.1 (2021-12-30)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.8.0...v0.8.1)
### Added
* Previous feature

## <a name="v0.8.0"></a>v0.8.0 (2020-12-17)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.7.1...v0.8.0)
### Changed
* Previous change

MD;

		$this->assertSame($expected, $result);
	}

	public function testPrepareReleaseRejectsEmptyUnreleasedSection()
	{
		$changelog = str_replace("### Added\n* New feature\n\n### Fixed\n* Bug fix\n\n", '', self::CHANGELOG."\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The Unreleased changelog section is empty.');

		Changelog::prepareRelease($changelog, 'v0.9.0', 'v0.8.1', '2026-12-26', 'https://github.com/tomzx/php-semver-checker-git');
	}

	public function testExtractReleaseNotes()
	{
		$notes = Changelog::extractReleaseNotes(self::CHANGELOG."\n", 'v0.8.1');

		$expected = <<<'MD'
### Added
* Previous feature
MD;

		$this->assertSame($expected, $notes);
	}

	public function testExtractReleaseNotesForPreparedRelease()
	{
		$prepared = Changelog::prepareRelease(
			self::CHANGELOG."\n",
			'v0.9.0',
			'v0.8.1',
			'2026-12-26',
			'https://github.com/tomzx/php-semver-checker-git'
		);

		$expected = <<<'MD'
### Added
* New feature

### Fixed
* Bug fix
MD;

		$this->assertSame($expected, Changelog::extractReleaseNotes($prepared, 'v0.9.0'));
	}

	public function testExtractReleaseNotesRejectsMissingSection()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not find changelog section for v0.9.0.');

		Changelog::extractReleaseNotes(self::CHANGELOG."\n", 'v0.9.0');
	}

	public function testExtractReleaseNotesSupportsPlainHeadingsAndCrlf()
	{
		$changelog = "# Changelog\r\n\r\n## v1.0.0 (2026-01-02)\r\n### Fixed\r\n* First fix\r\n\r\n## v0.9.0 (2025-12-01)\r\n### Added\r\n* Old feature\r\n";

		$this->assertSame("### Fixed\n* First fix", Changelog::extractReleaseNotes($changelog, 'v1.0.0'));
	}

	public function testExtractReleaseNotesRejectsEmptySection()
	{
		$changelog = "# Changelog\n\n## v1.0.0 (2026-01-02)\n\n## v0.9.0 (2025-12-01)\n### Added\n* Old feature\n";

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Changelog section for v1.0.0 is empty.');

		Changelog::extractReleaseNotes($changelog, 'v1.0.0');
	}

	public function testPrepareReleaseRejectsMissingUnreleasedSection()
	{
		$changelog = "# Changelog\n\n## <a name=\"v0.8.0\"></a>v0.8.0 (2020-12-17)\n### Changed\n* Previous change\n";

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not find the Unreleased changelog section.');

		Changelog::prepareRelease($changelog, 'v0.9.0', 'v0.8.0', '2026-12-26', 'https://github.com/tomzx/php-semver-checker-git');
	}
}
