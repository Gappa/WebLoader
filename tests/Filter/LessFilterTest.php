<?php
declare(strict_types=1);

namespace WebLoader\Test\Filter;

use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\DefaultOutputNamingConvention;
use WebLoader\FileCollection;
use WebLoader\Filter\LessFilter;

class LessFilterTest extends TestCase
{
	private LessFilter $filter;
	private Compiler $compiler;


	protected function setUp(): void
	{
		$this->filter = new LessFilter();

		$files = new FileCollection(__DIR__ . '/../fixtures');
		@mkdir($outputDir = __DIR__ . '/../temp/');
		$this->compiler = new Compiler($files, new DefaultOutputNamingConvention(), $outputDir, 'test');
	}


	public function testReplace(): void
	{
		$file = __DIR__ . '/../fixtures/style.less';
		$minified = $this->filter->__invoke(
			(string) file_get_contents($file),
			$this->compiler,
			$file
		);

		$this->assertSame(file_get_contents(__DIR__ . '/../fixtures/style.less.expected'), $minified);
	}


	public function testCompilesGivenCode(): void
	{
		// e.g. the output of VariablesFilter used as a file filter before LessFilter
		$code = "@import 'style2.less';\na { color: @textRed; width: 42px; background: url(img/x.png); }";
		$css = $this->filter->__invoke($code, $this->compiler, __DIR__ . '/../fixtures/style.less');

		$this->assertStringContainsString('width: 42px', $css, 'The given code must be compiled, not the file.');
		$this->assertStringContainsString('color: #be2025', $css, 'Imports relative to the file must work.');
		$this->assertStringContainsString('url(img/x.png)', $css, 'Relative URLs must stay as they are.');
		$this->assertStringNotContainsString('div.banners', $css);
	}
}
