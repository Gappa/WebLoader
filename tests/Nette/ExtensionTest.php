<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Nette\Bootstrap\Configurator;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Utils\Finder;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler as WebloaderCompiler;
use WebLoader\Exception\CompilationException;
use WebLoader\Nette\Extension;
use WebLoader\Nette\LoaderFactory;
use WebLoader\Nette\SymfonyConsole\GenerateCommand;
use WebLoader\Path;
use WebLoader\Test\Nette\fixtures\AssetProviderExtension;


class ExtensionTest extends TestCase
{
	private Container $container;
	private string $appDir;
	private string $wwwDir;
	private string $tempDir;
	private string $fixturesDir;
	private bool $debugMode;


	protected function setUp(): void
	{
		$this->appDir = __DIR__;
		$this->wwwDir = $this->appDir . '/..';
		$this->tempDir = $this->wwwDir . '/temp';
		$this->fixturesDir = $this->appDir . '/../fixtures';
		$this->debugMode = false;
	}


	/**
	 * @param list<string> $configFiles
	 * @param array<string, array<mixed>>|null $providedAssets assets of an IWebloaderAssetProvider extension
	 */
	private function prepareContainer(array $configFiles, ?array $providedAssets = null): void
	{
		$finder = Finder::findFiles('*')
			->exclude('.gitignore')
			->from($this->tempDir . '/cache');

		foreach ($finder as $file) {
			unlink((string) $file);
		}

		$configurator = new Configurator;
		$configurator->setTempDirectory($this->tempDir);

		/** @var string $file */
		foreach ($configFiles as $file) {
			$configurator->addConfig($file);
		}

		$configurator->addParameters([
			'wwwDir' => $this->wwwDir,
			'fixturesDir' => $this->fixturesDir,
			'tempDir' => $this->tempDir,
		]);

		if ($providedAssets !== null) {
			// the container cache key does not see the extension, so each set of assets needs its own class
			$configurator->addParameters(['container' => ['class' => 'ProviderContainer' . md5(serialize($providedAssets))]]);
			$configurator->onCompile[] = function (Configurator $configurator, Compiler $compiler) use ($providedAssets): void {
				$compiler->addExtension('provider', new AssetProviderExtension($providedAssets));
			};
		}

		$extension = new Extension($this->wwwDir, $this->debugMode);
		$extension->install($configurator);

		$this->container = @$configurator->createContainer(); // sends header X-Powered-By, ...
	}


	private function getCompiler(string $batch): WebloaderCompiler
	{
		$compiler = $this->container->getService("webloader.{$batch}Compiler");
		$this->assertInstanceOf(WebloaderCompiler::class, $compiler);
		return $compiler;
	}


	public function testJsCompilerService(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$this->assertSame('jsDefault', $this->getCompiler('jsDefault')->getName());
	}


	public function testExcludeFiles(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$files = $this->getCompiler('jsExclude')->getFileCollection()->getFiles();

		$this->assertTrue(in_array(Path::normalize($this->fixturesDir . '/a.txt'), $files, true));
		$this->assertFalse(in_array(Path::normalize($this->fixturesDir . '/dir/one.js'), $files, true));
	}


	public function testAsyncOn(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionAsyncTrue.neon',
		]);
		$this->assertTrue($this->getCompiler('jsDefault')->isAsync());
	}


	public function testAsyncOff(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionAsyncFalse.neon',
		]);
		$this->assertFalse($this->getCompiler('jsDefault')->isAsync());
	}


	public function testDeferOn(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionDeferTrue.neon',
		]);
		$this->assertTrue($this->getCompiler('jsDefault')->isDefer());
	}


	public function testDeferOff(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionDeferFalse.neon',
		]);
		$this->assertFalse($this->getCompiler('jsDefault')->isDefer());
	}


	public function testModule(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$this->assertFalse($this->getCompiler('jsDefault')->isModule());

		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionModuleTrue.neon',
		]);
		$this->assertTrue($this->getCompiler('jsDefault')->isModule());
	}


	public function testAbsoluteUrlOn(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionAbsoluteUrlTrue.neon',
		]);
		$this->assertTrue($this->getCompiler('jsDefault')->isAbsoluteUrl());
	}


	public function testAbsoluteUrlOff(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionAbsoluteUrlFalse.neon',
		]);
		$this->assertFalse($this->getCompiler('jsDefault')->isAbsoluteUrl());
	}


	public function testNonceSet(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionNonce.neon',
		]);
		$this->assertEquals('rAnd0m123', $this->getCompiler('jsDefault')->getNonce());
	}


	public function testNonceNotSet(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
		]);
		$this->assertNull($this->getCompiler('jsDefault')->getNonce());
	}


	public function testBatchFalseOverridesDefaults(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionBatchOverridesDefaults.neon',
		]);
		$this->assertFalse($this->getCompiler('jsDefault')->isAsync());
		$this->assertFalse($this->getCompiler('jsDefault')->isDefer());
		$this->assertTrue($this->getCompiler('jsExclude')->isAsync());
		$this->assertTrue($this->getCompiler('jsExclude')->isDefer());
	}


	public function testTempPathPerBatchType(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionTempPaths.neon',
		]);
		$factory = $this->container->getByType(LoaderFactory::class);

		$this->assertStringEndsWith('/css-temp', $factory->createCssLoader('default')->getTempPath());
		$this->assertStringEndsWith('/js-temp', $factory->createJavaScriptLoader('default')->getTempPath());
	}


	public function testNamingConventionPerBatch(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$default = $this->getCompiler('jsDefault');
		$exclude = $this->getCompiler('jsExclude');

		$this->assertNotSame($default->getOutputNamingConvention(), $exclude->getOutputNamingConvention());

		// without LoaderFactory, as GenerateCommand and the Tracy panel generate the files
		$this->assertStringStartsWith('default-', (string) $default->generate()?->getFileName());

		// creating a loader of another batch must not change the file name of this one
		$this->container->getByType(LoaderFactory::class)->createJavaScriptLoader('exclude');
		$this->assertStringStartsWith('default-', (string) $default->generate()?->getFileName());
		$this->assertStringStartsWith('exclude-', (string) $exclude->generate()?->getFileName());
		$this->assertStringStartsWith(
			'default-',
			(string) $this->getCompiler('cssDefault')->generate()?->getFileName(),
		);

		foreach (glob($this->tempDir . '/{default,exclude}-*', GLOB_BRACE) ?: [] as $file) {
			unlink($file);
		}
	}


	public function testBatchFromAssetProvider(): void
	{
		$this->prepareContainer(
			[$this->fixturesDir . '/extension.neon'],
			['js' => ['provided' => ['files' => ['a.txt'], 'async' => true]]],
		);
		$compiler = $this->getCompiler('jsProvided');

		$this->assertTrue($compiler->isAsync());
		$this->assertFalse($compiler->isDefer(), 'Unset values must come from the defaults.');
		$this->assertSame([Path::normalize($this->fixturesDir . '/a.txt')], $compiler->getFileCollection()->getFiles());
	}


	public function testAssetProviderCannotDefineDefaults(): void
	{
		$this->expectException(CompilationException::class);
		$this->expectExceptionMessage("may define only 'css' and 'js' batches, 'jsDefaults' given");
		$this->prepareContainer(
			[$this->fixturesDir . '/extension.neon'],
			['jsDefaults' => ['async' => true]],
		);
	}


	public function testGenerateCommandIsRegistered(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$command = $this->container->getByType(GenerateCommand::class);

		$this->assertSame('webloader:generate', $command->getName());
	}


	public function testInvalidFileDefinitionThrows(): void
	{
		$this->expectException(CompilationException::class);
		$this->expectExceptionMessage('A file must be a path or {files: masks, in|from: directory}, {"files":"*.js"} given.');
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionInvalidFiles.neon',
		]);
	}


	public function testLongRunningWorker(): void
	{
		$this->prepareContainer([
			$this->fixturesDir . '/extension.neon',
			$this->fixturesDir . '/extensionAbsoluteUrlTrue.neon',
		]);
		$factory = $this->container->getByType(LoaderFactory::class);
		$render = function () use ($factory): string {
			ob_start();
			$factory->createJavaScriptLoader('default')->render();
			return (string) ob_get_clean();
		};

		$this->assertStringContainsString('<script', $render());
		$this->assertSame('', $render(), 'The batch is rendered once per request.');

		// the worker replaces the request service for the next request, the other services stay
		$this->container->removeService('http.request');
		$this->container->addService('http.request', new Request(new UrlScript('https://next.example/')));

		$output = $render();
		$this->assertStringContainsString('<script', $output, 'The next request must render the batch again.');
		$this->assertStringContainsString('src="https://next.example/webtemp/', $output, 'URLs must use the current request.');

		foreach (glob($this->tempDir . '/default-*') ?: [] as $file) {
			unlink($file);
		}
	}


	public function testMetadataInPrivateTemp(): void
	{
		$this->prepareContainer([$this->fixturesDir . '/extension.neon']);
		$file = $this->getCompiler('cssDefault')->generate();
		$this->assertNotNull($file);

		$metadata = $this->tempDir . '/webloader/' . $file->getFileName() . '.json';
		$this->assertFileExists($metadata, 'Metadata belong to %tempDir%/webloader.');
		$this->assertFileDoesNotExist($file->getPath() . '.json', 'Nothing may be published next to the generated file.');

		unlink($metadata);
		unlink($file->getPath());
	}


	public function testExtensionName(): void
	{
		$class = 'ExtensionNameServiceContainer';

		$configurator = new Configurator;
		$configurator->setTempDirectory($this->tempDir);
		$configurator->addParameters(['container' => ['class' => $class]]);
		$configurator->onCompile[] = function (Configurator $configurator, Compiler $compiler) {
			$extension = new Extension($this->wwwDir, $this->debugMode);
			$compiler->addExtension('Foo', $extension);
		};
		$configurator->addConfig($this->fixturesDir . '/extensionName.neon');
		$container = $configurator->createContainer();

		$this->assertInstanceOf(
			WebloaderCompiler::class,
			$container->getService('Foo.cssDefaultCompiler')
		);
		$this->assertInstanceOf(
			WebloaderCompiler::class,
			$container->getService('Foo.jsDefaultCompiler')
		);
	}
}
