<?php

namespace PHPSemVerCheckerGit\Tests\SemanticVersioning;

use InvalidArgumentException;
use PHPSemVerCheckerGit\SemanticVersioning\SemanticVersion;
use PHPUnit\Framework\TestCase;

class SemanticVersionTest extends TestCase
{
	public function testParsesAndNormalizesVersions()
	{
		$version = new SemanticVersion('v1.2.3');
		$this->assertSame('1.2.3', $version->getVersion());
		$this->assertSame('1.2.3', (string) $version);
		$this->assertSame(1, $version->getMajor());
		$this->assertSame(2, $version->getMinor());
		$this->assertSame(3, $version->getPatch());
		$this->assertFalse($version->hasPrerelease());
		$this->assertNull($version->getPrerelease());
		$this->assertSame('1.2.3.0', $version->getComposerVersion());

		$prerelease = new SemanticVersion('1.2.3-beta.1');
		$this->assertSame('1.2.3-beta.1', $prerelease->getVersion());
		$this->assertSame('beta.1', $prerelease->getPrerelease());
		$this->assertTrue($prerelease->hasPrerelease());
		$this->assertSame('1.2.3.0-beta1', $prerelease->getComposerVersion());

		$copy = new SemanticVersion($prerelease);
		$this->assertSame('1.2.3-beta.1', $copy->getVersion());
		$this->assertTrue($copy->hasPrerelease());

		$buildMetadata = new SemanticVersion('1.2.3+build.5');
		$this->assertSame('1.2.3', $buildMetadata->getVersion());
		$this->assertFalse($buildMetadata->hasPrerelease());
	}

	public function testUsesFallbackComposerVersionForNonComposerPrerelease()
	{
		$version = new SemanticVersion('1.2.3-1');

		$this->assertSame('1.2.3-1', $version->getVersion());
		$this->assertSame('1.2.3.0-alpha1', $version->getComposerVersion());
	}

	public function testRejectsInvalidVersion()
	{
		$this->expectException(InvalidArgumentException::class);
		new SemanticVersion('1.2');
	}

	public function testIncrementsVersionComponents()
	{
		$this->assertSame('2.0.0', (new SemanticVersion('1.2.3'))->inc('major')->getVersion());
		$this->assertSame('1.3.0', (new SemanticVersion('1.2.3'))->inc('minor')->getVersion());
		$this->assertSame('1.2.4', (new SemanticVersion('1.2.3'))->inc('patch')->getVersion());
		$this->assertSame('1.2.3-0', (new SemanticVersion('1.2.3'))->inc('prerelease')->getVersion());
		$this->assertSame('1.2.3-2', (new SemanticVersion('1.2.3-1'))->inc('prerelease')->getVersion());
		$this->assertSame('1.2.3-beta.2', (new SemanticVersion('1.2.3-beta.1'))->inc('prerelease')->getVersion());
		$this->assertSame('1.2.3-alpha.0', (new SemanticVersion('1.2.3-alpha'))->inc('prerelease')->getVersion());
	}

	public function testRejectsInvalidIncrementComponent()
	{
		$this->expectException(InvalidArgumentException::class);
		(new SemanticVersion('1.2.3'))->inc('invalid');
	}

	public function testComparesVersions()
	{
		$this->assertSame(0, SemanticVersion::compare('v1.2.3', '1.2.3'));
		$this->assertSame(1, SemanticVersion::compare('1.2.4', '1.2.3'));
		$this->assertSame(-1, SemanticVersion::compare('1.2.3', '1.2.4'));
		$this->assertSame(1, SemanticVersion::compare('1.3.0', '1.2.9'));
		$this->assertSame(1, SemanticVersion::compare('2.0.0', '1.9.9'));
		$this->assertSame(-1, SemanticVersion::compare('1.2.3-beta.1', '1.2.3'));
		$this->assertSame(1, SemanticVersion::compare('1.2.3', '1.2.3-beta.1'));
		$this->assertSame(-1, SemanticVersion::compare('1.2.3-1', '1.2.3-2'));
		$this->assertSame(-1, SemanticVersion::compare('1.0.0-alpha', '1.0.0-alpha.1'));
		$this->assertSame(1, SemanticVersion::compare('1.0.0-alpha.1', '1.0.0-alpha'));
		$this->assertSame(-1, SemanticVersion::compare('1.0.0-1', '1.0.0-alpha'));
		$this->assertSame(1, SemanticVersion::compare('1.0.0-alpha', '1.0.0-1'));
		$this->assertSame(-1, SemanticVersion::compare('1.0.0-alpha', '1.0.0-beta'));
		$this->assertSame(1, SemanticVersion::compare('1.0.0-beta', '1.0.0-alpha'));
		$this->assertSame(0, SemanticVersion::compare('1.0.0-alpha', '1.0.0-alpha'));
		$this->assertTrue(SemanticVersion::eq('v1.2.3', '1.2.3'));
		$this->assertFalse(SemanticVersion::eq('1.2.3', '1.2.4'));
		$this->assertFalse(SemanticVersion::eq('1.2.3', 'invalid'));
	}

	public function testFindsMaxSatisfyingVersion()
	{
		$tags = ['v1.0.0', 'v1.2.3', 'v2.0.0', 'not-a-version'];

		$this->assertSame('v2.0.0', SemanticVersion::maxSatisfying($tags, '*'));
		$this->assertSame('v1.2.3', SemanticVersion::maxSatisfying($tags, '~1.0'));
		$this->assertSame('v1.2.3', SemanticVersion::maxSatisfying($tags, '^1.2'));
		$this->assertSame('v1.2.3', SemanticVersion::maxSatisfying($tags, '<2.0'));
		$this->assertSame('v1.2.3', SemanticVersion::maxSatisfying($tags, '1.2.*'));
		$this->assertNull(SemanticVersion::maxSatisfying($tags, '^3.0'));

		$versions = [new SemanticVersion('1.2.3'), new SemanticVersion('1.2.4-beta.1')];
		$this->assertSame('1.2.3', SemanticVersion::maxSatisfying($versions, '1.2.3'));
		$this->assertNull(SemanticVersion::maxSatisfying($versions, '^2.0'));
	}

	public function testRejectsInvalidConstraint()
	{
		$this->expectException(InvalidArgumentException::class);
		SemanticVersion::maxSatisfying(['1.0.0'], 'not a constraint');
	}
}
