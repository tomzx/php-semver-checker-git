<?php

namespace PHPSemVerCheckerGit\Repository;

use Gitter\Repository;

class CommitResolver
{
	/**
	 * @param \Gitter\Repository $repository
	 * @param string             $reference
	 * @return string
	 */
	public function resolve(Repository $repository, $reference)
	{
		$output = $repository->getClient()->run(
			$repository,
			'rev-parse --verify ' . escapeshellarg($reference . '^{commit}')
		);

		return trim($output);
	}
}
