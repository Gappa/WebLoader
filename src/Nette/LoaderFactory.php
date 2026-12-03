<?php

declare(strict_types=1);

namespace WebLoader\Nette;

use Nette\DI\Container;
use Nette\Http\IRequest;
use WeakMap;
use WebLoader\Compiler;


class LoaderFactory
{
	/**
	 * Batches rendered in each request. Keyed by the request object, so that in long-running workers
	 * (FrankenPHP, RoadRunner, Swoole), where this service outlives a request, every request starts clean.
	 * @var WeakMap<IRequest, array<string, true>>
	 */
	private WeakMap $renderedBatches;


	public function __construct(
		/** @var array<string> */
		private array $tempPaths,
		private string $extensionName,
		private Container $diContainer,
	) {
		$this->renderedBatches = new WeakMap;
	}


	public function markBatchAsRendered(string $batchName): void
	{
		$request = $this->getHttpRequest();
		$this->renderedBatches[$request] = [$batchName => true] + ($this->renderedBatches[$request] ?? []);
	}


	public function isBatchRendered(string $batchName): bool
	{
		return isset($this->renderedBatches[$this->getHttpRequest()][$batchName]);
	}


	/** The current request, taken from the container on each call, as a worker replaces it for every request */
	private function getHttpRequest(): IRequest
	{
		return $this->diContainer->getByType(IRequest::class);
	}


	private function getCompiler(string $name, string $type): Compiler
	{
		$serviceName = $this->extensionName . '.' . $type . ucfirst($name) . 'Compiler';

		/** @var Compiler $compiler */
		$compiler = $this->diContainer->getService($serviceName);

		return $compiler;
	}


	public function createCssLoader(string $name, bool $appendLastModified = true): CssLoader
	{
		$compiler = $this->getCompiler($name, 'css');

		return new CssLoader(
			$compiler,
			$this,
			$this->formatTempPath('css', $name, $compiler->isAbsoluteUrl()),
			$appendLastModified,
		);
	}


	public function createJavaScriptLoader(string $name, bool $appendLastModified = true): JavaScriptLoader
	{
		$compiler = $this->getCompiler($name, 'js');

		return new JavaScriptLoader(
			$compiler,
			$this,
			$this->formatTempPath('js', $name, $compiler->isAbsoluteUrl()),
			$appendLastModified,
		);
	}


	private function formatTempPath(string $type, string $name, bool $absoluteUrl = false): string
	{
		$lName = strtolower($name);
		$tempPath = $this->tempPaths[$type . '.' . $lName]
			?? $this->tempPaths[$lName] // BC: keys without type
			?? Extension::DEFAULT_TEMP_PATH;
		$method = $absoluteUrl ? 'getBaseUrl' : 'getBasePath';
		return rtrim($this->getHttpRequest()->getUrl()->withoutUserInfo()->{$method}(), '/') . '/' . $tempPath;
	}
}
