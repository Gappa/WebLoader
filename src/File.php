<?php

declare(strict_types=1);

namespace WebLoader;

use Nette\Utils\FileSystem;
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
		private ?string $contentHash = null,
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


	/**
	 * Short hash of the content, changes only when the content changes (unlike the modification time, e.g. after a deploy).
	 */
	public function getContentHash(): string
	{
		return $this->contentHash ??= self::hashContent(FileSystem::read($this->file->getPathname()));
	}


	/** @internal */
	public static function hashContent(string $content): string
	{
		return substr(md5($content), 0, 12);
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
