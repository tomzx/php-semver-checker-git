# Changelog

This project follows [Semantic Versioning 2.0.0](http://semver.org/).

## <a name="unreleased"></a>Unreleased
### Added
* Fixture-repository PHAR smoke test covering `compare`, GitHub annotations, `suggest`, `history`, `--version` and `list`
* Unit and integration coverage for Git repository operations, working tree changes, source filtering, reporters, semantic versions, CLI error paths and release automation

### Changed
* CI builds and smoke-tests the PHAR on every push, while uploading artifacts and creating releases only for tags
* Build the PHAR with production dependencies only
* Corrected test namespace autoloading to map `PHPSemVerCheckerGit\Tests\` to `tests`

### Fixed
* Restore the original branch when `compare` or `suggest` fails during a scan
* Include deleted paths when Git detects renames in `compare --uncommitted`

## <a name="v0.12.0"></a>v0.12.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.11.0...v0.12.0)
### Added
* `history` command to compare consecutive semantic version tags and report suggested versions
* `history --jobs=N` option to analyze tag pairs in parallel

### Changed
* Optimized `history` with batched Git object extraction, garbage collection between pairs, and optional parallel workers
* Bumped `tomzx/php-semver-checker` to ^0.20.0
* Removed unused legacy repository class, shared temporary directory cleanup, and updated README links
* Replaced `klaussilveira/gitter` with an internal Git repository wrapper and `vierbergenlars/php-semver` with `composer/semver`

## <a name="v0.11.0"></a>v0.11.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.10.0...v0.11.0)
### Added
* `compare --uncommitted` to compare staged, unstaged and untracked changes against a commit
* `compare --to-github-annotations <file>` to output GitHub check annotations
* `suggest` compares the previous semantic version tag when HEAD matches the selected tag

### Changed
* Smoke-test the PHAR in the release workflow before uploading it

## <a name="v0.10.0"></a>v0.10.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.9.0...v0.10.0)
### Added
* `--only-version` option for `suggest` to output only the suggested semantic version

### Fixed
* `compare` resolves both revisions before checking out so `HEAD` can be used as the after revision

## <a name="v0.9.0"></a>v0.9.0 (2026-12-26)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.8.1...v0.9.0)
### Added
* Support for PHP 8.2, 8.3, 8.4, 8.5 and 8.6
* Build .phar with GitHub Actions

### Changed
* Bumped minimum PHP version to ^8.2 to follow currently supported PHP versions
* Bumped `tomzx/php-semver-checker` to ^0.18.0
* Bumped `symfony/console` to ^6.0 || ^7.0
* Bumped `nikic/php-parser` to ^5.9 to support PHP 8.6
* Updated CI workflow to the latest GitHub Actions versions
* Automated the release process with `scripts/release.php` and changelog-derived GitHub release notes

### Fixed
* Updated `symfony/yaml` to a patched version for CVE-2026-123792
* Use explicit nullable parameter types to avoid PHP 8.4+ deprecation notices

## <a name="v0.8.1"></a>v0.8.1 (2021-12-30)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.8.0...v0.8.1)
### Added
* Support for PHP 8.1

### Changed
* Update `php-semver-checker` to v0.15.1
* Update `klaussilveira/gitter` dependency

## <a name="v0.8.0"></a>v0.8.0 (2020-12-17)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.7.1...v0.8.0)
### Added
* Support for PHP 7.3, 7.4, 8.0

### Changed
* Refactor SuggestCommand [#27](https://github.com/tomzx/php-semver-checker-git/pull/27)
* Replace travis-ci with GitHub actions
* Update `php-semver-checker` to v0.14.0

### Removed
* Support for PHP 5.6, 7.0, 7.1 and 7.2
* Use of scrutinizer-ci during CI

## <a name="v0.7.1"></a>v0.7.1 (2018-02-08)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.7.0...v0.7.1)
### Changed
* Remove dependency to herrera-io/phar-update in box.json

## <a name="v0.7.0"></a>v0.7.0 (2018-02-08)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.6.0...v0.7.0)
### Changed
* Update composer outdated dependencies

### Removed
* Remove the self-update command

## <a name="v0.6.0"></a>v0.6.0 (2017-12-09)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.5.4...v0.6.0)
### Added
* Add support for PHP 7.0/7.1/7.2 during parsing of files

### Changed
* Update `php-semver-checker` to v0.11.0

## <a name="v0.5.4"></a>v0.5.4 (2017-01-21)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.5.3...v0.5.4)
### Fixed
* [#24] Invalid Version: v2.0.0BETA1 when parsing Symfony repository
* [#25] Invalid Version: [[]] when no tag can be found

## <a name="v0.5.3"></a>v0.5.3 (2016-05-13)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.5.2...v0.5.3)
### Changed
* Update `php-semver-checker` to v0.10.0

## <a name="v0.5.2"></a>v0.5.2 (2016-02-11)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.5.1...v0.5.2)
### Changed
* Update `php-semver-checker` to v0.9.1

## <a name="v0.5.1"></a>v0.5.1 (2016-01-23)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.5.0...v0.5.1)
### Changed
* Update `php-semver-checker` to v0.8.1
* Pass an `InspectableArgvInput` object when calling `Application::run()`

## <a name="v0.5.0"></a>v0.5.0 (2016-01-23)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.4.2...v0.5.0)
### Added
* `php-semver-checker-git` can now be called from `vendor/bin/php-semver-checker-git`
* [#15] Read `php-semver-checker-git.yaml` configuration file by default
* [#17] Add configuration file support

### Changed
* Update `php-semver-checker` to v0.8.0

## <a name="v0.4.2"></a>v0.4.2 (2015-06-25)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.4.1...v0.4.2)
### Changed
* Update `php-semver-checker` to v0.7.0

## <a name="v0.4.1"></a>v0.4.1 (2015-06-20)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.4.0...v0.4.1)
### Changed
* Update `php-semver-checker` to v0.6.3

## <a name="v0.4.0"></a>v0.4.0 (2015-05-03)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.3.0...v0.4.0)
### Added
* Support for includes/excludes through the command line options

### Removed
* Console argument for source-before/after have been replaced with the `--include-before`/`--include-after` options

### Fixed
* Fix a minor issue where a `MINOR` would be suggested instead of a `PATCH` for version <1.0.0

## <a name="v0.3.0"></a>v0.3.0 (2015-05-02)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.2.0...v0.3.0)
### Added
* Support for self-updating of the phar file through a new `SelfUpdateCommand`
* You can run the `suggest` command and pass it a `--tag=~1.0` option (support semantic versioning constraints)
* Display on what the `suggest` command result is based using the `--details` option

### Changed
* Replace PHPSemVerChecker `JSONReporter` with a PHPSemVerCheckerGIT `JSONReporter`
	* Adds a before/after hash to the exported JSON
* Increased `xdebug.max_nesting_level` to 5000

## <a name="v0.2.0"></a>v0.2.0 (2015-01-25)
[Full Changelog](https://github.com/tomzx/php-semver-checker-git/compare/v0.1.0...v0.2.0)
### Added
* Filter source based on the list of modified files between two given commits
* Added `--to-json` option to the compare command
* Added a `suggest` command which will compare a semantic versioned tag against a commit
* Allowed the `suggest` command to run on detached HEAD by passing the `--allow-detached` option
* Scanned files and time/memory tracking statistics

### Removed
* Removed target from the `compare` command arguments

## <a name="v0.1.0"></a>v0.1.0 (2015-01-23)

Initial release
