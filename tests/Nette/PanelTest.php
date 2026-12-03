<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\FileCollection;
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


	public function testWatchFilesCountAsSources(): void
	{
		$watched = __DIR__ . '/../temp/deleted-later.less';
		file_put_contents($watched, 'x');

		$panel = new Panel;
		// like a LESS file importing partials: dir/two.js (16 B) is only watched, a.txt (3 B) is both
		$panel->addLoader('jsDefault', $this->createCompiler('jsDefault', ['a.txt'], ['a.txt', 'dir/two.js', $watched]));
		unlink($watched); // deleted after the configuration was built

		$html = $panel->getPanel();
		$this->assertStringContainsString('<th>Watched files (imports)</th>', $html);
		$this->assertStringContainsString('>two.js</td>', $html);
		$this->assertSame(1, substr_count($html, '>a.txt</td>'), 'A file both loaded and watched is counted once.');
		$this->assertStringNotContainsString('deleted-later.less', $html);
		$this->assertStringContainsString('19 B sources, 4 B combined', $html);
		$this->assertStringContainsString('Ratio: <strong>21%</strong>', $html);
	}


	/**
	 * @param list<string> $files
	 * @param list<string> $watchFiles
	 */
	private function createCompiler(string $name, array $files, array $watchFiles = []): Compiler
	{
		$collection = new FileCollection(__DIR__ . '/../fixtures');
		$collection->addFiles($files);
		$collection->addWatchFiles($watchFiles);
		return Compiler::createJsCompiler($collection, __DIR__ . '/../temp', $name);
	}
}
