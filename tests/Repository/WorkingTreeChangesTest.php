<?php

namespace PHPSemVerCheckerGit\Tests\Repository;

use PHPSemVerCheckerGit\Repository\GitRepository;
use PHPSemVerCheckerGit\Repository\WorkingTreeChanges;
use PHPSemVerCheckerGit\Tests\Support\RepositoryTestCase;

class WorkingTreeChangesTest extends RepositoryTestCase
{
	public function testListsChangedStagedUntrackedAndDeletedFiles(): void
	{
		$this->initializeRepository();
		$this->writeRepositoryFile('src/A.php', "<?php\n");
		$this->writeRepositoryFile('src/Deleted.php', "<?php\n");
		$this->commitAll('initial');

		$this->writeRepositoryFile('src/A.php', "<?php\n// changed\n");
		$this->writeRepositoryFile('src/Staged.php', "<?php\n");
		$this->runGit(['add', 'src/Staged.php']);
		unlink($this->temporaryDirectory . '/src/Deleted.php');
		$this->writeRepositoryFile('src/Untracked.php', "<?php\n");

		$changes = new WorkingTreeChanges(new GitRepository($this->temporaryDirectory));

		$this->assertSame(
			['src/A.php', 'src/Deleted.php', 'src/Staged.php', 'src/Untracked.php'],
			$changes->getChangedFiles('HEAD')
		);
	}

	public function testListsChangedFilesBetweenCommits(): void
	{
		$this->initializeRepository();
		$this->writeRepositoryFile('src/A.php', "<?php\n");
		$this->writeRepositoryFile('src/Deleted.php', "<?php\n");
		$firstCommit = $this->commitAll('first');

		$this->writeRepositoryFile('src/A.php', "<?php\n// changed\n");
		$this->writeRepositoryFile('src/Added.php', "<?php\n");
		unlink($this->temporaryDirectory . '/src/Deleted.php');
		$this->commitAll('second');

		$changes = new WorkingTreeChanges(new GitRepository($this->temporaryDirectory));

		$this->assertSame(['src/A.php', 'src/Added.php', 'src/Deleted.php'], $changes->getChangedFilesBetween($firstCommit, 'HEAD'));
		$this->assertSame([], $changes->getChangedFilesBetween('HEAD', 'HEAD'));
	}

	public function testExportsFilesFromCommitIncludingNestedPaths(): void
	{
		$this->initializeRepository();
		$contents = "<?php\n// line 1\n// line 2\n";
		$this->writeRepositoryFile('src/Nested/File.php', $contents);
		$this->commitAll('first');

		$changes = new WorkingTreeChanges(new GitRepository($this->temporaryDirectory));
		$destination = $this->temporaryDirectory . '/export';
		mkdir($destination, 0777, true);

		$changes->exportFilesFromCommit('HEAD', ['src/Nested/File.php'], $destination);
		$this->assertSame($contents, file_get_contents($destination . '/src/Nested/File.php'));

		$missingDestination = $this->temporaryDirectory . '/export-missing';
		mkdir($missingDestination, 0777, true);
		$changes->exportFilesFromCommit('HEAD', ['src/Missing.php'], $missingDestination);
		$this->assertFalse(file_exists($missingDestination . '/src/Missing.php'));

		$changes->exportFilesFromCommit('HEAD', [], $missingDestination);
		$this->assertFalse(file_exists($missingDestination . '/src/Missing.php'));
	}
}
