<?php

namespace PHPSemVerCheckerGit\Repository;

class CommitResolver
{
	/**
	 * @param \PHPSemVerCheckerGit\Repository\GitRepository $repository
	 * @param string             $reference
	 * @return string
	 */
	public function resolve(GitRepository $repository, $reference)
	{
		return $repository->resolveCommit($reference);
	}
}
