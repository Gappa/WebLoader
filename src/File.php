<?php

declare(strict_types=1);

namespace WebLoader;

use SplFileInfo;


final class File
{
	private SplFileInfo $file;


	public function __construct(
		string $path,
		/** @var array<int|string, string> */
		private array $sourceFiles,
		/** @var list<string> */
		private array $dependencies = [],
	) {
		$this->file = new SplFileInfo($path);
	}


	public function getFileName(): string
	{
		return $this->file->getBasename();
	}


	public function getPath(): string
	{
		return $this->file->getPathname();
	}


	public function getLastModified(): int
	{
		return $this->file->getMTime();
	}


	/** @return array<int|string, string> */
	public function getSourceFiles(): array
	{
		return $this->sourceFiles;
	}


	/**
	 * Files the filters loaded besides the source files, e.g. LESS/SCSS imports.
	 * Known when the file was compiled in this request or its metadata were saved (Compiler::setMetadataDir()).
	 * @return list<string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}
}
