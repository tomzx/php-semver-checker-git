<?php

namespace PHPSemVerCheckerGit\Tests;

use PHPSemVerChecker\Analyzer\Analyzer;
use PHPSemVerChecker\Finder\Finder;
use PHPSemVerChecker\Scanner\Scanner;
use PHPSemVerCheckerGit\Repository\GitRepository;
use PHPSemVerCheckerGit\SourceFileProcessor;
use PHPSemVerCheckerGit\Tests\Support\RepositoryTestCase;
use Symfony\Component\Console\Output\NullOutput;

class SourceFileProcessorTest extends RepositoryTestCase
{
	public function testScansAndFiltersModifiedPhpFiles(): void
	{
		$this->initializeRepository();
		$this->writeRepositoryFile('src/Keep.php', "<?php\nclass Keep { public function before() {} }\n");
		$this->writeRepositoryFile('src/Other.php', "<?php\nclass Other {}\n");
		$firstCommit = $this->commitAll('first');

		$this->writeRepositoryFile('src/Keep.php', "<?php\nclass Keep { public function after() {} }\n");
		$this->commitAll('second');

		$repository = new GitRepository($this->temporaryDirectory);
		$processor = new SourceFileProcessor(
			new \PHPSemVerCheckerGit\Filter\SourceFilter(),
			$repository,
			new NullOutput(),
			new Finder(),
			$this->temporaryDirectory,
			[$this->temporaryDirectory . '/README.md', $this->temporaryDirectory . '/src/Keep.php']
		);

		$processed = $processor->processFileList($firstCommit, 'src', null);
		$filtered = $processed->getFiltered();
		$unfiltered = $processed->getUnfiltered();

		$this->assertSame(1, $processed->getFilteredCount());
		$this->assertSame(2, $processed->getUnfilteredCount());
		$this->assertCount(1, $filtered);
		$this->assertSame(realpath($this->temporaryDirectory . '/src/Keep.php'), $filtered[0]);
		$this->assertCount(2, $unfiltered);
		$this->assertInstanceOf(Scanner::class, $processed->getScanner());

		$report = (new Analyzer())->analyze($processed->getScanner()->getRegistry(), (new Scanner())->getRegistry());
		$this->assertNotEmpty($report->getDifferences());
	}
}
