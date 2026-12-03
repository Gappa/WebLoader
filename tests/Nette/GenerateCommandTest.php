<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Mockery;
use Nette\DI\Container;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use WebLoader\Compiler;
use WebLoader\Contract\IOutputNamingConvention;
use WebLoader\FileCollection;
use WebLoader\Nette\SymfonyConsole\GenerateCommand;


class GenerateCommandTest extends TestCase
{
	private Compiler $compiler;
	private CommandTester $tester;


	protected function setUp(): void
	{
		$files = new FileCollection(__DIR__ . '/../fixtures');
		$files->addFiles(['a.txt', 'b.txt']);
		$this->compiler = new Compiler(
			$files,
			new class implements IOutputNamingConvention {
				public function getFilename(array $files, Compiler $compiler): string
				{
					return 'generate-command-test.txt';
				}
			},
			__DIR__ . '/../temp',
			'jsTest',
		);

		$container = Mockery::mock(Container::class);
		$container->shouldReceive('findByType')->with(Compiler::class)->andReturn(['webloader.jsTestCompiler']);
		$container->shouldReceive('getService')->with('webloader.jsTestCompiler')->andReturn($this->compiler);

		$this->tester = new CommandTester(new GenerateCommand($container));
	}


	protected function tearDown(): void
	{
		@unlink($this->getOutputFile());
	}


	public function testGenerateKeepsUpToDateFile(): void
	{
		$this->writeStaleOutput();

		$this->assertSame(0, $this->tester->execute([]));
		$this->assertSame('stale', file_get_contents($this->getOutputFile()));
	}


	public function testForceRegeneratesFile(): void
	{
		$this->writeStaleOutput();

		$this->assertSame(0, $this->tester->execute(['--force' => true]));
		$this->assertStringContainsString('abc', (string) file_get_contents($this->getOutputFile()));
		$this->assertFalse($this->compiler->isDebugging(), 'Debugging mode must be restored after the run.');
	}


	private function writeStaleOutput(): void
	{
		// newer than the sources, so a regular run considers it up to date
		file_put_contents($this->getOutputFile(), 'stale');
		touch($this->getOutputFile(), time() + 10);
	}


	private function getOutputFile(): string
	{
		return __DIR__ . '/../temp/generate-command-test.txt';
	}
}
