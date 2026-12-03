<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\DefaultOutputNamingConvention;
use WebLoader\FileCollection;
use WebLoader\Filter\ScssFilter;
use WebLoader\Filter\VariablesFilter;


class ScssFilterTest extends TestCase
{
	use MockeryPHPUnitIntegration;

	private ScssFilter $filter;
	private Compiler $compiler;


	protected function setUp(): void
	{
		$this->filter = new ScssFilter;

		$files = new FileCollection(__DIR__ . '/../fixtures');
		@mkdir($outputDir = __DIR__ . '/../temp/');
		$this->compiler = new Compiler($files, new DefaultOutputNamingConvention, $outputDir, 'test');
	}


	public function testReplace(): void
	{
		$file = __DIR__ . '/../fixtures/style.scss';
		$less = ($this->filter)(
			(string) file_get_contents($file),
			$this->compiler,
			$file
		);
		$this->assertSame(file_get_contents(__DIR__ . '/../fixtures/style.scss.expected'), $less);
	}


	public function testReportsImportsAsPaths(): void
	{
		$file = __DIR__ . '/../fixtures/style.scss';
		$compiler = Mockery::mock(Compiler::class);
		$compiler->shouldReceive('addDependency')->once()->with((string) realpath(__DIR__ . '/../fixtures/style2.scss'));

		($this->filter)((string) file_get_contents($file), $compiler, $file);
	}


	public function testImportAbsolutePath(): void
	{
		$file = __DIR__ . '/../fixtures/styleAbsolute.scss';
		$filter = new VariablesFilter([
			'fixturesAbsolutePath' => (string) realpath(__DIR__ . '/../fixtures'),
		]);
		$code = (string) file_get_contents($file);
		$filtered = $filter($code);
		$less = ($this->filter)($filtered, $this->compiler, $file);
		$this->assertSame(file_get_contents(__DIR__ . '/../fixtures/styleAbsolute.scss.expected'), $less);
	}
}
