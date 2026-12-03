<?php

declare(strict_types=1);

namespace WebLoader;

use Nette\Utils\FileSystem;
use WebLoader\Contract\IFileCollection;
use WebLoader\Contract\IFileFilter;
use WebLoader\Contract\IFilter;
use WebLoader\Contract\IOutputNamingConvention;
use WebLoader\Exception\CompilationException;
use WebLoader\Exception\FileNotFoundException;
use WebLoader\Exception\InvalidArgumentException;
use WebLoader\Exception\WebLoaderException;


/**
 * Compiler
 *
 * @author Jan Marek
 */
class Compiler
{
	private IFileCollection $collection;
	private IOutputNamingConvention $namingConvention;
	private string $outputDir;

	/** @var list<callable> */
	private array $filters = [];

	/** @var list<callable> */
	private array $fileFilters = [];

	private bool $checkLastModified = true;
	private bool $debugging = false;
	private bool $async = false;
	private bool $defer = false;
	private bool $absoluteUrl = false;
	private ?string $nonce = null;


	public function __construct(
		IFileCollection $files,
		IOutputNamingConvention $convention,
		string $outputDir,
		private readonly string $name,
	) {
		$this->collection = $files;
		$this->namingConvention = $convention;
		$this->setOutputDir($outputDir);
	}


	/**
	 * Create compiler with predefined css output naming convention
	 */
	public static function createCssCompiler(IFileCollection $files, string $outputDir, string $name): self
	{
		return new self(
			$files,
			DefaultOutputNamingConvention::createCssConvention(),
			$outputDir,
			$name,
		);
	}


	/**
	 * Create compiler with predefined javascript output naming convention
	 */
	public static function createJsCompiler(IFileCollection $files, string $outputDir, string $name): self
	{
		return new self(
			$files,
			DefaultOutputNamingConvention::createJsConvention(),
			$outputDir,
			$name,
		);
	}


	public function enableDebugging(bool $allow = true): void
	{
		$this->debugging = (bool) $allow;
	}


	public function isDebugging(): bool
	{
		return $this->debugging;
	}


	public function getNonce(): ?string
	{
		return $this->nonce ?? $this->getGlobalNonce();
	}


	public function setNonce(?string $nonce): void
	{
		$this->nonce = $nonce;
	}


	public function getOutputDir(): string
	{
		return $this->outputDir;
	}


	public function setOutputDir(string $tempPath): void
	{
		$tempPath = Path::normalize($tempPath);

		if (!is_dir($tempPath)) {
			throw new FileNotFoundException("Temp path '$tempPath' does not exist.");
		}

		if (!is_writable($tempPath)) {
			throw new InvalidArgumentException("Directory '$tempPath' is not writeable.");
		}

		$this->outputDir = $tempPath;
	}


	public function isAsync(): bool
	{
		return $this->async;
	}


	public function setAsync(bool $async): self
	{
		$this->async = $async;
		return $this;
	}


	public function isDefer(): bool
	{
		return $this->defer;
	}


	public function setDefer(bool $defer): self
	{
		$this->defer = $defer;
		return $this;
	}


	public function isAbsoluteUrl(): bool
	{
		return $this->absoluteUrl;
	}


	public function setAbsoluteUrl(bool $absoluteUrl): self
	{
		$this->absoluteUrl = $absoluteUrl;
		return $this;
	}


	/**
	 * Set check last modified
	 */
	public function setCheckLastModified(bool $checkLastModified): void
	{
		$this->checkLastModified = $checkLastModified;
	}


	/**
	 * Get last modified timestamp of newest file
	 * @param list<string>|null $files
	 */
	public function getLastModified(?array $files = null): int
	{
		if ($files === null) {
			$files = $this->collection->getFiles();
		}

		$modified = 0;

		/** @var string $file */
		foreach ($files as $file) {
			// a deleted watch file is skipped; a missing source file fails later in loadFile()
			$mtime = is_file($file) ? filemtime($file) : false;
			if ($mtime !== false) {
				$modified = max($modified, $mtime);
			}
		}

		return (int) $modified;
	}


	/**
	 * Get joined content of all files
	 * @param array<int|string, string>|null $files
	 */
	public function getContent(?array $files = null): string
	{
		if ($files === null) {
			$files = $this->collection->getFiles();
		}

		// load content
		$content = '';
		foreach ($files as $file) {
			$content .= PHP_EOL . $this->loadFile($file);
		}

		// apply filters
		foreach ($this->filters as $i => $filter) {
			$content = $this->checkFilterResult($filter($content, $this), "Filter #$i");
		}

		return $content;
	}


	public function generate(): ?File
	{
		$files = $this->collection->getFiles();

		if ($files === []) {
			return null;
		}

		if ($this->checkLastModified) {
			$watchFiles = array_unique([...$files, ...$this->collection->getWatchFiles()]);
			$watchFiles = array_values($watchFiles);
		} else {
			$watchFiles = [];
		}

		return $this->generateFiles($files, $watchFiles);
	}


	public function getName(): string
	{
		return $this->name;
	}


	/**
	 * @param list<string> $files
	 * @param list<string> $watchFiles
	 */
	protected function generateFiles(array $files, array $watchFiles = []): File
	{
		$name = $this->namingConvention->getFilename($files, $this);
		$path = $this->outputDir . '/' . $name;
		$lastModified = $this->checkLastModified
			? $this->getLastModified($watchFiles)
			: 0;

		if (!file_exists($path) || $lastModified > filemtime($path) || $this->debugging === true) {
			$this->writeAtomically($path, $this->getContent($files));
		}

		return new File($path, $files);
	}


	/**
	 * Writes to a temporary file and renames it, so a concurrent request
	 * never reads a half-written file (rename within one directory is atomic).
	 */
	private function writeAtomically(string $path, string $content): void
	{
		$tempPath = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
		try {
			FileSystem::write($tempPath, $content);
			// native rename() replaces the target atomically; FileSystem::rename() deletes it first
			if (!@rename($tempPath, $path)) { // @ - converted to exception
				throw new WebLoaderException(sprintf("Unable to write file '%s'. %s", $path, error_get_last()['message'] ?? ''));
			}
		} finally {
			if (is_file($tempPath)) {
				@unlink($tempPath); // @ - best effort cleanup after a failure
			}
		}
	}


	protected function loadFile(string $file): string
	{
		$content = is_file($file) ? @file_get_contents($file) : false; // @ - converted to exception below
		if ($content === false) {
			throw new FileNotFoundException("Unable to read file '$file'.");
		}

		foreach ($this->fileFilters as $i => $filter) {
			$content = $this->checkFilterResult($filter($content, $this, $file), "File filter #$i for '$file'");
		}

		return $content;
	}


	/** @throws CompilationException */
	private function checkFilterResult(mixed $result, string $filter): string
	{
		if (!is_string($result)) {
			throw new CompilationException(sprintf('%s of compiler %s must return a string, %s returned.', $filter, $this->name, get_debug_type($result)));
		}

		return $result;
	}


	public function getFileCollection(): IFileCollection
	{
		return $this->collection;
	}


	public function getOutputNamingConvention(): IOutputNamingConvention
	{
		return $this->namingConvention;
	}


	public function setFileCollection(IFileCollection $collection): void
	{
		$this->collection = $collection;
	}


	public function setOutputNamingConvention(IOutputNamingConvention $namingConvention): void
	{
		$this->namingConvention = $namingConvention;
	}


	/**
	 * Adds a filter of the joined content: an IFilter, or any callable with the same signature.
	 * @param IFilter|callable(string, self): string $filter
	 * @throws InvalidArgumentException for a filter that needs the file name (only IFileFilter)
	 */
	public function addFilter(callable $filter): void
	{
		if ($filter instanceof IFileFilter && !$filter instanceof IFilter) {
			throw new InvalidArgumentException(sprintf(
				'%s filters single files and needs the file name; add it as a file filter (fileFilters).',
				$filter::class,
			));
		}

		$this->filters[] = $filter;
	}


	/** @return list<callable> */
	public function getFilters(): array
	{
		return $this->filters;
	}


	/**
	 * Adds a filter of each file: an IFileFilter, or any callable with the same signature.
	 * @param IFileFilter|callable(string, self, string): string $filter
	 */
	public function addFileFilter(callable $filter): void
	{
		$this->fileFilters[] = $filter;
	}


	/** @return list<callable> */
	public function getFileFilters(): array
	{
		return $this->fileFilters;
	}


	/** Copy from \Tracy\Helpers::getNonce() */
	private function getGlobalNonce(): ?string
	{
		return preg_match('#^Content-Security-Policy(?:-Report-Only)?:.*\sscript-src\s+(?:[^;]+\s)?\'nonce-([\w+/]+=*)\'#mi', implode("\n", headers_list()), $m)
			? $m[1]
			: null;
	}
}
