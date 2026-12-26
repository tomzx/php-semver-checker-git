<?php

namespace PHPSemVerCheckerGit\Tests\Release;

use PHPSemVerCheckerGit\Release\Release;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/../../scripts/Release.php';

class ReleaseTest extends TestCase
{
	public function testNormalizeVersion()
	{
		$this->assertSame('v0.9.0', Release::normalizeVersion('0.9.0'));
		$this->assertSame('v0.9.0', Release::normalizeVersion('v0.9.0'));
	}

	public function testNormalizeVersionRejectsInvalidVersion()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Version must use the X.Y.Z format.');

		Release::normalizeVersion('0.9');
	}

	public function testNextBranchAlias()
	{
		$this->assertSame('0.10-dev', Release::nextBranchAlias('v0.9.0', '0.9-dev'));
		$this->assertSame('0.10-dev', Release::nextBranchAlias('v0.9.1', '0.10-dev'));
		$this->assertSame('1.1-dev', Release::nextBranchAlias('v1.0.0', '0.9-dev'));
	}

	public function testUpdateComposerBranchAlias()
	{
		$composerJson = file_get_contents(__DIR__.'/../../composer.json');
		$this->assertIsString($composerJson);

		$updated = Release::updateComposerBranchAlias($composerJson, '0.10-dev');

		$this->assertStringContainsString('"dev-master": "0.10-dev"', $updated);
		$this->assertSame($updated, Release::updateComposerBranchAlias($updated, '0.10-dev'));
	}

	public function testComposerContentHashMatchesLockFile()
	{
		$composerJson = file_get_contents(__DIR__.'/../../composer.json');
		$composerLock = file_get_contents(__DIR__.'/../../composer.lock');
		$this->assertIsString($composerJson);
		$this->assertIsString($composerLock);
		$this->assertSame(1, preg_match('/"content-hash": "([0-9a-f]{32})"/', $composerLock, $matches));

		$this->assertSame($matches[1], Release::composerContentHash($composerJson));
	}

	public function testUpdateLockContentHash()
	{
		$composerJson = file_get_contents(__DIR__.'/../../composer.json');
		$composerLock = file_get_contents(__DIR__.'/../../composer.lock');
		$this->assertIsString($composerJson);
		$this->assertIsString($composerLock);

		$updatedComposerJson = Release::updateComposerBranchAlias($composerJson, '0.10-dev');
		$updatedLock = Release::updateLockContentHash($composerLock, $updatedComposerJson);
		$expectedHash = Release::composerContentHash($updatedComposerJson);

		$this->assertStringContainsString('"content-hash": "'.$expectedHash.'"', $updatedLock);
	}

	public function testCurrentBranchAlias()
	{
		$composerJson = file_get_contents(__DIR__.'/../../composer.json');
		$this->assertIsString($composerJson);

		$this->assertMatchesRegularExpression('/^\d+\.\d+-dev$/', Release::currentBranchAlias($composerJson));
	}

	public function testCurrentBranchAliasRejectsMissingAlias()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not find extra.branch-alias.dev-master in composer.json.');

		Release::currentBranchAlias('{"name":"tomzx/php-semver-checker-git"}');
	}

	public function testNextBranchAliasRejectsInvalidInputs()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Unexpected branch alias format: invalid.');

		Release::nextBranchAlias('v0.9.0', 'invalid');
	}

	public function testUpdateComposerBranchAliasRejectsMissingAlias()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not update extra.branch-alias.dev-master in composer.json.');

		Release::updateComposerBranchAlias('{"name":"tomzx/php-semver-checker-git"}', '0.10-dev');
	}

	public function testUpdateLockContentHashRejectsMissingHash()
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not update content-hash in composer.lock.');

		Release::updateLockContentHash('{"packages":[]}', '{"name":"tomzx/php-semver-checker-git"}');
	}

	public function testNormalizeVersionTrimsInput()
	{
		$this->assertSame('v0.9.0', Release::normalizeVersion(' v0.9.0 '));
	}
}
