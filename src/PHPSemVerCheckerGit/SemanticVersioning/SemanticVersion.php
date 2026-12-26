<?php

namespace PHPSemVerCheckerGit\SemanticVersioning;

use Composer\Semver\Constraint\Constraint;
use Composer\Semver\VersionParser;
use InvalidArgumentException;
use UnexpectedValueException;

class SemanticVersion
{
	/**
	 * @var \Composer\Semver\VersionParser|null
	 */
	private static $parser;

	/**
	 * @var int
	 */
	private $major;

	/**
	 * @var int
	 */
	private $minor;

	/**
	 * @var int
	 */
	private $patch;

	/**
	 * @var string|null
	 */
	private $prerelease;

	/**
	 * @var string
	 */
	private $composerVersion;

	/**
	 * @param string|self $version
	 */
	public function __construct($version)
	{
		if ($version instanceof self) {
			$this->major = $version->major;
			$this->minor = $version->minor;
			$this->patch = $version->patch;
			$this->prerelease = $version->prerelease;
			$this->composerVersion = $version->composerVersion;
			return;
		}

		$value = trim((string)$version);
		if (!preg_match('/^v?(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?(?:\+[0-9A-Za-z.-]+)?$/i', $value, $matches)) {
			throw new InvalidArgumentException('Invalid version: ' . $value);
		}
		$this->major = (int)$matches[1];
		$this->minor = (int)$matches[2];
		$this->patch = (int)$matches[3];
		$this->prerelease = isset($matches[4]) && $matches[4] !== '' ? $matches[4] : null;
		$this->composerVersion = $this->buildComposerVersion();
	}

	/**
	 * @param string $version
	 * @return bool
	 */
	public static function isValid($version)
	{
		try {
			new self($version);
			return true;
		} catch (InvalidArgumentException $e) {
			return false;
		}
	}

	/**
	 * @return string
	 */
	public function getVersion()
	{
		$version = $this->major . '.' . $this->minor . '.' . $this->patch;
		if ($this->prerelease !== null) {
			$version .= '-' . $this->prerelease;
		}
		return $version;
	}

	/**
	 * @return string
	 */
	public function __toString()
	{
		return $this->getVersion();
	}

	/**
	 * @return int
	 */
	public function getMajor()
	{
		return $this->major;
	}

	/**
	 * @return int
	 */
	public function getMinor()
	{
		return $this->minor;
	}

	/**
	 * @return int
	 */
	public function getPatch()
	{
		return $this->patch;
	}

	/**
	 * @return string|null
	 */
	public function getPrerelease()
	{
		return $this->prerelease;
	}

	/**
	 * @return bool
	 */
	public function hasPrerelease()
	{
		return $this->prerelease !== null;
	}

	/**
	 * @return string
	 */
	public function getComposerVersion()
	{
		return $this->composerVersion;
	}

	/**
	 * @param string $component
	 * @return $this
	 */
	public function inc($component)
	{
		switch ($component) {
			case 'major':
				$this->major++;
				$this->minor = 0;
				$this->patch = 0;
				$this->prerelease = null;
				break;
			case 'minor':
				$this->minor++;
				$this->patch = 0;
				$this->prerelease = null;
				break;
			case 'patch':
				$this->patch++;
				$this->prerelease = null;
				break;
			case 'prerelease':
				if ($this->prerelease === null || $this->prerelease === '') {
					$this->prerelease = '0';
				} else {
					$parts = explode('.', $this->prerelease);
					$incremented = false;
					for ($index = count($parts) - 1; $index >= 0; $index--) {
						if (ctype_digit($parts[$index])) {
							$parts[$index] = (string)((int)$parts[$index] + 1);
							$incremented = true;
							break;
						}
					}
					if (!$incremented) {
						$parts[] = '0';
					}
					$this->prerelease = implode('.', $parts);
				}
				break;
			default:
				throw new InvalidArgumentException('Invalid increment component: ' . $component);
		}
		$this->composerVersion = $this->buildComposerVersion();
		return $this;
	}

	/**
	 * @param string|self $left
	 * @param string|self $right
	 * @return int
	 */
	public static function compare($left, $right)
	{
		$leftVersion = $left instanceof self ? $left : new self($left);
		$rightVersion = $right instanceof self ? $right : new self($right);

		foreach (['major', 'minor', 'patch'] as $part) {
			$leftValue = $leftVersion->$part;
			$rightValue = $rightVersion->$part;
			if ($leftValue !== $rightValue) {
				return $leftValue < $rightValue ? -1 : 1;
			}
		}

		return self::comparePrerelease($leftVersion->prerelease, $rightVersion->prerelease);
	}

	/**
	 * @param string|self $left
	 * @param string|self $right
	 * @return bool
	 */
	public static function eq($left, $right)
	{
		try {
			return self::compare($left, $right) === 0;
		} catch (InvalidArgumentException $e) {
			return false;
		}
	}

	/**
	 * @param string[] $versions
	 * @param string   $constraint
	 * @return string|null
	 */
	public static function maxSatisfying(array $versions, $constraint)
	{
		try {
			$parsedConstraint = self::parser()->parseConstraints($constraint);
		} catch (UnexpectedValueException $e) {
			throw new InvalidArgumentException('Invalid version constraint: ' . $constraint, 0, $e);
		}

		$best = null;
		$bestVersion = null;
		foreach ($versions as $candidate) {
			if ($candidate instanceof self) {
				$version = $candidate;
				$value = $candidate->getVersion();
			} else {
				try {
					$version = new self($candidate);
				} catch (InvalidArgumentException $e) {
					continue;
				}
				$value = (string)$candidate;
			}
			$provider = new Constraint('==', $version->getComposerVersion());
			if (!$parsedConstraint->matches($provider)) {
				continue;
			}
			if ($bestVersion === null || self::compare($version, $bestVersion) > 0) {
				$best = $value;
				$bestVersion = $version;
			}
		}
		return $best;
	}

	/**
	 * @param string|null $left
	 * @param string|null $right
	 * @return int
	 */
	private static function comparePrerelease($left, $right)
	{
		if ($left === null && $right === null) {
			return 0;
		}
		if ($left === null) {
			return 1;
		}
		if ($right === null) {
			return -1;
		}

		$leftParts = explode('.', $left);
		$rightParts = explode('.', $right);
		$length = max(count($leftParts), count($rightParts));
		for ($index = 0; $index < $length; $index++) {
			if (!isset($leftParts[$index])) {
				return -1;
			}
			if (!isset($rightParts[$index])) {
				return 1;
			}
			$leftPart = $leftParts[$index];
			$rightPart = $rightParts[$index];
			$leftNumeric = ctype_digit($leftPart);
			$rightNumeric = ctype_digit($rightPart);
			if ($leftNumeric && $rightNumeric) {
				if ((int)$leftPart !== (int)$rightPart) {
					return (int)$leftPart < (int)$rightPart ? -1 : 1;
				}
			} elseif ($leftNumeric !== $rightNumeric) {
				return $leftNumeric ? -1 : 1;
			} elseif ($leftPart !== $rightPart) {
				return strcmp($leftPart, $rightPart) < 0 ? -1 : 1;
			}
		}
		return 0;
	}

	/**
	 * @return string
	 */
	private function buildComposerVersion()
	{
		try {
			return self::parser()->normalize($this->getVersion());
		} catch (UnexpectedValueException $e) {
			$prerelease = preg_replace('/[^0-9A-Za-z]/', '', $this->prerelease ?? '');
			return sprintf(
				'%d.%d.%d.0-alpha%s',
				$this->major,
				$this->minor,
				$this->patch,
				$prerelease === '' ? '0' : $prerelease
			);
		}
	}

	/**
	 * @return \Composer\Semver\VersionParser
	 */
	private static function parser()
	{
		if (self::$parser === null) {
			self::$parser = new VersionParser();
		}
		return self::$parser;
	}
}
