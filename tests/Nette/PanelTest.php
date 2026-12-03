<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Latte\Essential\Filters as Helpers;
use Nette\Utils\Strings;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\FileCollection;
use WebLoader\Filter\LessFilter;
use WebLoader\Nette\Diagnostics\Panel;


class PanelTest extends TestCase
{
	protected function tearDown(): void
	{
		foreach (glob(__DIR__ . '/../temp/*.{js,css}', GLOB_BRACE) ?: [] as $file) {
			unlink($file);
		}
	}


	public function testEmptyPanel(): void
	{
		$panel = new Panel;
		$panel->addLoader('jsEmpty', $this->createCompiler('jsEmpty', []));

		$this->assertSame('', $panel->getTab(), 'Without generated files the tab is hidden.');
	}


	public function testSizesAndFiles(): void
	{
		$panel = new Panel;
		// a.txt (3 B) + dir/one.js (9 B), joined by the compiler with a newline before each file
		$panel->addLoader('jsDefault', $this->createCompiler('jsDefault', ['a.txt', 'dir/one.js']));
		$panel->addLoader('jsEmpty', $this->createCompiler('jsEmpty', []));

		$tab = $panel->getTab();
		$this->assertStringContainsString('WebLoader', $tab);
		$this->assertStringContainsString('14 B', $tab, 'Combined size: 3 + 9 bytes and 2 newlines.');

		$html = $panel->getPanel();
		$this->assertStringContainsString('<th style="font-size: 1.1em;">default</th>', $html, 'Group is the batch name without the type.');
		$this->assertStringContainsString('<th>JavaScript files</th>', $html);
		$this->assertStringContainsString('<td title="', $html);
		$this->assertStringContainsString('>a.txt</td>', $html);
		$this->assertStringContainsString('>one.js</td>', $html);
		$this->assertStringContainsString('12 B sources, 14 B combined', $html);
		$this->assertStringContainsString('Ratio: <strong>117%</strong>', $html);
	}


	public function testImportsCountAsSources(): void
	{
		$fixtures = __DIR__ . '/../fixtures';
		$files = new FileCollection($fixtures);
		$files->addFile('style.less'); // imports style2.less
		$compiler = Compiler::createCssCompiler($files, __DIR__ . '/../temp', 'cssLess');
		$compiler->addFileFilter(new LessFilter);
		$compiler->enableDebugging(); // compiled now, whatever is in the temp

		$panel = new Panel;
		$panel->addLoader('cssLess', $compiler);
		$html = $panel->getPanel();

		// collapsed by default, the heading toggles the list
		$this->assertStringContainsString(
			'<th><a href="#" class="tracy-toggle tracy-collapsed" data-tracy-ref="^table tbody">Imported files (1)</a></th>',
			$html,
		);
		$this->assertMatchesRegularExpression('~<tbody class="tracy-collapsed">\s*<tr>\s*<td title="[^"]+">style2\.less</td>~', $html);
		$this->assertStringContainsString('<th>Less files</th>', $html, 'The other groups stay expanded.');
		$sources = filesize($fixtures . '/style.less') + filesize($fixtures . '/style2.less');
		$this->assertStringContainsString((new Helpers)->bytes($sources) . ' sources', Strings::normalize(html_entity_decode($html)));
	}


	/** @param list<string> $files */
	private function createCompiler(string $name, array $files): Compiler
	{
		$collection = new FileCollection(__DIR__ . '/../fixtures');
		$collection->addFiles($files);
		return Compiler::createJsCompiler($collection, __DIR__ . '/../temp', $name);
	}
}
