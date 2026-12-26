<?php

namespace PHPSemVerCheckerGit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class TemporaryDirectory
{
	/**
	 * @var string
	 */
	private $path;

	/**
	 * @param string $prefix
	 */
	public function __construct($prefix = 'php-semver-checker-git-')
	{
		$this->path = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(8));
		if (!mkdir($this->path, 0777, true) && !is_dir($this->path)) {
			throw new RuntimeException('Could not create temporary directory: ' . $this->path);
		}
	}

	/**
	 * @return string
	 */
	public function getPath()
	{
		return $this->path;
	}

	/**
	 * @return void
	 */
	public function remove()
	{
		if (!is_dir($this->path)) {
			return;
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($iterator as $item) {
			if ($item->isDir() && !$item->isLink()) {
				rmdir($item->getPathname());
			} else {
				unlink($item->getPathname());
			}
		}
		rmdir($this->path);
	}
}
