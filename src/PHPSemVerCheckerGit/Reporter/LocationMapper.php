<?php

namespace PHPSemVerCheckerGit\Reporter;

class LocationMapper
{
	/**
	 * @var string
	 */
	private $rootDirectory;

	/**
	 * @var string[]
	 */
	private $prefixMap = [];

	/**
	 * @param string   $rootDirectory
	 * @param string[] $prefixMap
	 */
	public function __construct($rootDirectory, array $prefixMap = [])
	{
		$this->rootDirectory = $this->normalize($rootDirectory);
		foreach ($prefixMap as $from => $to) {
			$this->prefixMap[$this->normalize($from)] = $this->normalize($to);
		}
	}

	/**
	 * @param string $location
	 * @return string
	 */
	public function resolve($location)
	{
		$normalized = $this->normalize($location);
		foreach ($this->prefixMap as $from => $to) {
			if ($normalized === $from || str_starts_with($normalized, $from.'/')) {
				return $to . substr($normalized, strlen($from));
			}
		}
		return $normalized;
	}

	/**
	 * @param string $location
	 * @return string
	 */
	public function toRelative($location)
	{
		$resolved = $this->resolve($location);
		if ($resolved === $this->rootDirectory) {
			return '';
		}
		$prefix = $this->rootDirectory.'/';
		if (str_starts_with($resolved, $prefix)) {
			return substr($resolved, strlen($prefix));
		}
		return ltrim($resolved, '/');
	}

	/**
	 * @param string $path
	 * @return string
	 */
	private function normalize($path)
	{
		return rtrim(str_replace('\\', '/', (string)$path), '/');
	}
}
