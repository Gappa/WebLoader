<?php

declare(strict_types=1);

namespace WebLoader\Nette;

use Nette\Application\UI\Control;
use Nette\Utils\Html;
use WebLoader\Compiler;
use WebLoader\Enum\RenderMode;
use WebLoader\File;


/**
 * Web loader
 *
 * @author Jan Marek
 * @license MIT
 */
abstract class WebLoader extends Control
{
	private RenderMode $renderMode = RenderMode::LINK;


	public function __construct(
		protected Compiler $compiler,
		protected LoaderFactory $loaderFactory,
		private string $tempPath,
		private readonly bool $appendLastModified,
	) {
	}


	public function getCompiler(): Compiler
	{
		return $this->compiler;
	}


	public function setCompiler(Compiler $compiler): void
	{
		$this->compiler = $compiler;
	}


	public function getTempPath(): string
	{
		return $this->tempPath;
	}


	public function setTempPath(string $tempPath): void
	{
		$this->tempPath = $tempPath;
	}


	/**
	 * Get html element including generated content
	 */
	abstract public function getElement(File $file): Html;


	abstract public function getInlineElement(File $file): Html;


	public function setRenderMode(RenderMode $renderMode): void
	{
		$this->renderMode = $renderMode;
	}


	protected function getUrl(File $file): string
	{
		return $this->getGeneratedFilePath($file);
	}


	/**
	 * Generate compiled file(s) and render link(s) in the render mode set by setRenderMode()
	 */
	public function render(): void
	{
		$this->renderAs($this->renderMode);
	}


	/** Renders the content inline; the render mode of the loader stays unchanged */
	public function renderInline(): void
	{
		$this->renderAs(RenderMode::INLINE);
	}


	/** Renders only the URL; the render mode of the loader stays unchanged */
	public function renderUrl(): void
	{
		$this->renderAs(RenderMode::URL);
	}


	private function renderAs(RenderMode $mode): void
	{
		// the URL alone does not put the batch into the page (e.g. preload), so it is always printed
		// and does not count as rendered; link and inline are printed only once per request
		$isUrl = $mode === RenderMode::URL;

		if (!$isUrl && $this->isRendered()) {
			return;
		}

		$file = $this->compiler->generate();

		if ($file === null) {
			return;
		}

		$output = match ($mode) {
			RenderMode::URL => $this->getUrl($file),
			RenderMode::LINK => $this->getElement($file),
			RenderMode::INLINE => $this->getInlineElement($file),
		};

		if (!$isUrl) {
			$this->markAsRendered();
		}

		echo $output, PHP_EOL;
	}


	protected function getGeneratedFilePath(File $file): string
	{
		$path = $this->tempPath . '/' . $file->getFileName();

		if ($this->appendLastModified) {
			$path .= '?' . $file->getLastModified();
		}

		return $path;
	}


	protected function isRendered(): bool
	{
		return $this->loaderFactory->isBatchRendered($this->compiler->getName());
	}


	protected function markAsRendered(): void
	{
		$this->loaderFactory->markBatchAsRendered($this->compiler->getName());
	}
}
