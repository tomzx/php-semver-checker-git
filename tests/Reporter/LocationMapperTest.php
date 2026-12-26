<?php

namespace PHPSemVerCheckerGit\Tests\Reporter;

use PHPSemVerCheckerGit\Reporter\LocationMapper;
use PHPUnit\Framework\TestCase;

class LocationMapperTest extends TestCase
{
	public function testMapsPrefixedLocationsToRepositoryPaths(): void
	{
		$mapper = new LocationMapper('/work/repo', ['/tmp/worktree/' => '/work/repo/']);

		$this->assertSame('/work/repo/src/Foo.php', $mapper->resolve('/tmp/worktree/src/Foo.php'));
		$this->assertSame('/work/repo', $mapper->resolve('/tmp/worktree'));
		$this->assertSame('/tmp/worktree2/src/Foo.php', $mapper->resolve('/tmp/worktree2/src/Foo.php'));
		$this->assertSame('/work/repo/src/Foo.php', $mapper->resolve('/work/repo/src/Foo.php'));
	}

	public function testConvertsLocationsToRelativePaths(): void
	{
		$mapper = new LocationMapper('/work/repo/');

		$this->assertSame('', $mapper->toRelative('/work/repo'));
		$this->assertSame('src/Foo.php', $mapper->toRelative('/work/repo/src/Foo.php'));
		$this->assertSame('other/File.php', $mapper->toRelative('/other/File.php'));

		$windowsMapper = new LocationMapper('C:\\repo\\');
		$this->assertSame('C:/repo/src/Foo.php', $windowsMapper->resolve('C:\\repo\\src\\Foo.php'));
		$this->assertSame('src/Foo.php', $windowsMapper->toRelative('C:\\repo\\src\\Foo.php'));
	}
}
