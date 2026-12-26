<?php

namespace PHPSemVerCheckerGit\Tests\Repository;

use PHPSemVerCheckerGit\Repository\CommitResolver;
use PHPSemVerCheckerGit\Repository\GitRepository;
use PHPSemVerCheckerGit\Tests\Support\RepositoryTestCase;
use RuntimeException;

class GitRepositoryTest extends RepositoryTestCase
{
	public function testRejectsMissingDirectory(): void
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('There is no GIT repository at ');

		new GitRepository($this->temporaryDirectory . '/missing');
	}

	public function testRejectsNonRepositoryDirectory(): void
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('There is no GIT repository at ');

		new GitRepository($this->temporaryDirectory);
	}

	public function testRunsGitOperations(): void
	{
		$this->initializeRepository();
		$this->writeRepositoryFile('src/A.php', "<?php\n");
		$firstCommit = $this->commitAll('first');
		$this->runGit(['tag', 'v1.0.0']);
		$this->writeRepositoryFile('src/B.php', "<?php\n");
		$secondCommit = $this->commitAll('second');
		$this->runGit(['tag', 'v2.0.0']);

		$repository = new GitRepository($this->temporaryDirectory);

		$this->assertSame(realpath($this->temporaryDirectory), $repository->getPath());
		$this->assertSame($secondCommit, $repository->revParse('HEAD'));
		$this->assertSame($firstCommit, $repository->resolveCommit('v1.0.0'));
		$this->assertSame($secondCommit, $repository->resolveCommit('v2.0.0'));
		$this->assertSame(trim($this->runGit(['branch', '--show-current'])), $repository->getCurrentBranch());
		$this->assertEqualsCanonicalizing(['v1.0.0', 'v2.0.0'], $repository->getTags());
		$this->assertSame([], $repository->getModifiedFiles($secondCommit, $secondCommit));

		$this->runGit(['tag', 'v0.1.0']);
		$this->writeRepositoryFile('src/A.php', "<?php\n// changed\n");
		$this->writeRepositoryFile('src/C.php', "<?php\n");
		$thirdCommit = $this->commitAll('third');
		$this->assertSame(['src/A.php', 'src/C.php'], $repository->getModifiedFiles($secondCommit, $thirdCommit));

		$repository->checkout($firstCommit);
		$this->assertSame($firstCommit, $repository->revParse('HEAD'));
		$this->assertNull($repository->getCurrentBranch());
	}

	public function testCommitResolverResolvesReferences(): void
	{
		$this->initializeRepository();
		$this->writeRepositoryFile('src/A.php', "<?php\n");
		$commit = $this->commitAll('first');
		$this->runGit(['tag', 'v1.0.0']);

		$repository = new GitRepository($this->temporaryDirectory);
		$resolver = new CommitResolver();

		$this->assertSame($commit, $resolver->resolve($repository, 'HEAD'));
		$this->assertSame($commit, $resolver->resolve($repository, 'v1.0.0'));
	}
}
