<?php

namespace PHPSemVerCheckerGit\Tests;

use PHPSemVerCheckerGit\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

class TemporaryDirectoryTest extends TestCase
{
	public function testCreatesAndRemovesDirectory()
	{
		$temporaryDirectory = new TemporaryDirectory();
		$path = $temporaryDirectory->getPath();
		$this->assertTrue(is_dir($path));

		mkdir($path . '/nested');
		file_put_contents($path . '/nested/file.txt', 'content');

		$temporaryDirectory->remove();
		$this->assertFalse(is_dir($path));

		$temporaryDirectory->remove();
		$this->assertFalse(is_dir($path));
	}
}
