<?php

declare(strict_types=1);

namespace WebLoader\Nette\Diagnostics;

use Latte;
use Latte\Essential\Filters;
use Tracy\Debugger;
use Tracy\IBarPanel;
use WebLoader\Compiler;


/**
 * Debugger panel.
 * @author Adam Klvač
 */
class Panel implements IBarPanel
{
	/** group of the watch files in the panel, they are usually the imports of LESS/SCSS files */
	private const Watched = '~watched';

	/** @var array<string, string>  */
	public static array $types = [
		'css' => 'CSS files',
		'js' => 'JavaScript files',
		'less' => 'Less files',
		'scss' => 'Sass files',
		self::Watched => 'Watched files (imports)',
	];

	/** @var Compiler[] */
	private array $compilers = [];

	/** @var array{original: int, combined: int, ratio: float}|null */
	private ?array $size = null;

	/** @var array<int|string, mixed> */
	private array $files;

	/** @var array<string, array<string, array{original: int, combined: int}>> */
	private array $sizes;


	public function __construct()
	{
		Debugger::getBar()->addPanel($this);
	}


	/**
	 * Registers a compiler.
	 *
	 * @return Panel
	 */
	public function addLoader(string $name, Compiler $compiler): self
	{
		$this->compilers[$name] = $compiler;
		return $this;
	}


	/**
	 * Computes the info.
	 * @return array{original: int, combined: int, ratio: float}
	 */
	private function compute(): array
	{
		if ($this->size !== null) {
			return $this->size;
		}

		$original = 0;
		$combined = 0;
		$this->files = $this->sizes = [];

		/**
		 * @var string $name
		 * @var Compiler $compiler
		 */
		foreach ($this->compilers as $name => $compiler) {
			$group = lcfirst(substr($name, $name[0] === 'c' ? 3 : 2));

			if (!isset($this->files[$group])) {
				$this->files[$group] = [];
			}

			$groupSizes = $this->sizes[$group] ?? ['.' => ['original' => 0, 'combined' => 0]];

			$generated = $compiler->generate();

			if ($generated === null) {
				$this->sizes[$group] = $groupSizes;
				continue;
			}

			$generatedSize = (int) filesize($compiler->getOutputDir() . DIRECTORY_SEPARATOR . $generated->getFileName());
			$combined += $generatedSize;

			$groupOriginal = $groupSizes['.']['original'];

			// watch files count too: compilers of LESS/SCSS put the imported files into the output,
			// so the output compared with the listed files alone looks bigger than its sources
			$sourceFiles = $generated->getSourceFiles();
			$files = array_fill_keys($sourceFiles, null);
			foreach (array_diff($compiler->getFileCollection()->getWatchFiles(), $sourceFiles) as $watchFile) {
				$files[$watchFile] = self::Watched;
			}

			foreach ($files as $file => $kind) {
				$file = (string) $file;
				if (!is_file($file)) {
					continue; // a deleted watch file
				}

				$extension = $kind ?? strtolower(pathinfo($file, PATHINFO_EXTENSION));
				$file = str_replace('\\', DIRECTORY_SEPARATOR, (string) realpath($file));
				$fileSize = (int) filesize($file);

				if (!isset($this->files[$group][$extension])) {
					$this->files[$group][$extension] = [];
				}

				$this->files[$group][$extension][] = [
					'name' => basename($file),
					'full' => $file,
					'size' => $fileSize,
				];

				$extensionSize = $groupSizes[$extension] ?? ['original' => 0, 'combined' => 0];
				$groupSizes[$extension] = [
					'original' => $extensionSize['original'] + $fileSize,
					'combined' => $extensionSize['combined'],
				];

				$original += $fileSize;
				$groupOriginal += $fileSize;
			}

			$groupSizes['.'] = [
				'original' => $groupOriginal,
				'combined' => $groupSizes['.']['combined'] + $generatedSize,
			];
			$this->sizes[$group] = $groupSizes;
		}

		return $this->size = [
			'original' => $original,
			'combined' => $combined,
			'ratio' => $original !== 0 ? ($combined / $original) * 100 : 0.0,
		];
	}


	/**
	 * Renders loaded files table.
	 */
	private function getTable(): string
	{
		$latte = new Latte\Engine;

		$latte->addFilter('extension', fn(string $extension): string => self::$types[$extension] ?? $extension);

		return $latte->renderToString(__DIR__ . '/panel.latte', [
			'files' => $this->files,
			'sizes' => $this->sizes,
			'size' => $this->size,
		]);
	}


	/**
	 * Returns panel content.
	 */
	public function getPanel(): string
	{
		return $this->compute() ? $this->getTable() : ''; // @phpstan-ignore ternary.alwaysTrue
	}


	/**
	 * Returns panel tab.
	 */
	public function getTab(): string
	{
		$this->compute();

		if (empty($this->size['combined'])) {
			return '';
		}

		return '<span title="WebLoader">'
			. '<svg viewBox="0 -50 600 600" style="vertical-align: bottom; width:1.23em; height:1.55em"><polygon fill="#1565C0" points="75.089,23.98 58.245,108.778 403.138,108.778 392.289,163.309 47.111,163.309 30.549,248.104 375.445,248.104 356.027,344.887 217.273,390.856 96.789,344.887 105.069,302.921 20.272,302.921 0,404.559 199.286,480.791 428.831,404.559 504.771,23.98"/></svg>'
			. new Filters()->bytes($this->size['combined'])
			. '</span>';
	}
}
