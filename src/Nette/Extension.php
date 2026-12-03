<?php

declare(strict_types=1);

namespace WebLoader\Nette;

use Nette\Bootstrap\Configurator;
use Nette\DI\Compiler;
use Nette\DI\CompilerExtension;
use Nette\DI\ContainerBuilder;
use Nette\Schema\Expect;
use Nette\Schema\Helpers as SchemaHelpers;
use Nette\Schema\Processor;
use Nette\Schema\Schema;
use Nette\Utils\Finder;
use Symfony\Component\Console\Command\Command;
use WebLoader\BatchCollection;
use WebLoader\Compiler as WebloaderCompiler;
use WebLoader\Contract\IWebloaderAssetProvider;
use WebLoader\DefaultOutputNamingConvention;
use WebLoader\Exception\BatchAlreadyExistsException;
use WebLoader\Exception\CompilationException;
use WebLoader\Exception\FileNotFoundException;
use WebLoader\FileCollection;
use WebLoader\Nette\Diagnostics\Panel;
use WebLoader\Nette\SymfonyConsole\GenerateCommand;


/**
 * @author Jan Marek
 *
 * @phpstan-type BatchConfig array{
 *     checkLastModified: bool,
 *     debug: bool,
 *     sourceDir: string,
 *     tempDir: string,
 *     tempPath: string,
 *     files: array<mixed>,
 *     watchFiles: array<mixed>,
 *     filters: array<mixed>,
 *     fileFilters: array<mixed>,
 *     async: bool,
 *     defer: bool,
 *     module: bool,
 *     nonce: ?string,
 *     absoluteUrl: bool,
 *     namingConvention: string,
 * }
 * @phpstan-type Config array{
 *     jsDefaults: BatchConfig,
 *     cssDefaults: BatchConfig,
 *     js: array<string, array<string, mixed>>|null,
 *     css: array<string, array<string, mixed>>|null,
 *     debugger: bool,
 * }
 */
class Extension extends CompilerExtension
{
	public const DEFAULT_TEMP_PATH = 'webtemp';
	public const EXTENSION_NAME = 'webloader';

	private BatchCollection $batchCollection;


	public function __construct(
		private string $wwwDir,
		private bool $debugMode,
	) {
		$this->batchCollection = new BatchCollection;
	}


	private function getJsConfigSchema(bool $useDefaults = false): Schema
	{
		$checkLastModified = $useDefaults ? true : null;
		$debug = $useDefaults ? false : null;
		$sourceDir = $useDefaults ? ($this->wwwDir . '/js') : null;
		$tempDir = $useDefaults ? ($this->wwwDir . '/' . self::DEFAULT_TEMP_PATH) : null;
		$tempPath = $useDefaults ? self::DEFAULT_TEMP_PATH : null;
		$async = $useDefaults ? false : null;
		$defer = $useDefaults ? false : null;
		$module = $useDefaults ? false : null;
		$absoluteUrl = $useDefaults ? false : null;
		$namingConvention = $useDefaults
			? ('@' . $this->prefix('jsNamingConvention'))
			: null;

		return Expect::structure([
			'checkLastModified' => Expect::bool($checkLastModified),
			'debug' => Expect::bool($debug),
			'sourceDir' => Expect::string($sourceDir),
			'tempDir' => Expect::string($tempDir),
			'tempPath' => Expect::string($tempPath),
			'files' => Expect::array(),
			'watchFiles' => Expect::array(),
			'filters' => Expect::array(),
			'fileFilters' => Expect::array(),
			'async' => Expect::bool($async),
			'defer' => Expect::bool($defer),
			'module' => Expect::bool($module),
			'nonce' => Expect::string()->nullable(),
			'absoluteUrl' => Expect::bool($absoluteUrl),
			'namingConvention' => Expect::string($namingConvention),
		]);
	}


	private function getCssConfigSchema(bool $useDefaults = false): Schema
	{
		$checkLastModified = $useDefaults ? true : null;
		$debug = $useDefaults ? false : null;
		$sourceDir = $useDefaults ? ($this->wwwDir . '/css') : null;
		$tempDir = $useDefaults ? ($this->wwwDir . '/' . self::DEFAULT_TEMP_PATH) : null;
		$tempPath = $useDefaults ? self::DEFAULT_TEMP_PATH : null;
		$async = $useDefaults ? false : null;
		$defer = $useDefaults ? false : null;
		$module = $useDefaults ? false : null;
		$absoluteUrl = $useDefaults ? false : null;
		$namingConvention = $useDefaults
			? ('@' . $this->prefix('cssNamingConvention'))
			: null;

		return Expect::structure([
			'checkLastModified' => Expect::bool($checkLastModified),
			'debug' => Expect::bool($debug),
			'sourceDir' => Expect::string($sourceDir),
			'tempDir' => Expect::string($tempDir),
			'tempPath' => Expect::string($tempPath),
			'files' => Expect::array(),
			'watchFiles' => Expect::array(),
			'filters' => Expect::array(),
			'fileFilters' => Expect::array(),
			'async' => Expect::bool($async),
			'defer' => Expect::bool($defer),
			'module' => Expect::bool($module),
			'nonce' => Expect::string()->nullable(),
			'absoluteUrl' => Expect::bool($absoluteUrl),
			'namingConvention' => Expect::string($namingConvention),
		]);
	}


	public function getConfigSchema(): Schema
	{
		return Expect::structure([
			'jsDefaults' => $this->getJsConfigSchema(true),
			'cssDefaults' => $this->getCssConfigSchema(true),
			'js' => Expect::arrayOf($this->getJsConfigSchema())->nullable(),
			'css' => Expect::arrayOf($this->getCssConfigSchema())->nullable(),
			'debugger' => Expect::bool($this->debugMode),
		]);
	}


	public function loadConfiguration(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->normalizeConfig($this->getConfig());

		$builder->addDefinition($this->prefix('cssNamingConvention'))
			->setFactory('WebLoader\DefaultOutputNamingConvention::createCssConvention');

		$builder->addDefinition($this->prefix('jsNamingConvention'))
			->setFactory('WebLoader\DefaultOutputNamingConvention::createJsConvention');

		if ($config['debugger']) {
			$builder->addDefinition($this->prefix('tracyPanel'))
				->setType(Panel::class);
		}

		$builder->parameters['webloader'] = $config;

		$loaderFactoryTempPaths = [];

		$this->extractBatchesFromExtensions();
		$this->extractNormalBatches($config);

		$batchTypes = $this->batchCollection->getBatches();
		foreach ($batchTypes as $type => $batches) {
			foreach ($batches as $name => $batch) {
				$batch = array_filter($batch, fn($value) => $value !== null);
				$batch = SchemaHelpers::merge($batch, $type === 'css' ? $config['cssDefaults'] : $config['jsDefaults']);

				if (!is_array($batch)) {
					throw new CompilationException('Batch config not valid.');
				}

				/** @var BatchConfig $batch the defaults are complete, so the merged batch is too */

				// each batch gets its own default naming convention with the batch name as prefix,
				// so the file name does not depend on which loaders were created before
				if ($batch['namingConvention'] === '@' . $this->prefix($type . 'NamingConvention')) {
					$conventionService = $this->prefix($type . ucfirst($name) . 'NamingConvention');
					$builder->addDefinition($conventionService)
						->setFactory(DefaultOutputNamingConvention::class . ($type === 'css' ? '::createCssConvention' : '::createJsConvention'))
						->addSetup('setPrefix', [$name . '-'])
						->setAutowired(false);
					$batch['namingConvention'] = '@' . $conventionService;
				}

				$this->addWebLoader($builder, $type . ucfirst($name), $batch);
				$loaderFactoryTempPaths[$type . '.' . strtolower($name)] = $batch['tempPath'];

				if (!is_dir($batch['tempDir']) || !is_writable($batch['tempDir'])) {
					throw new CompilationException(sprintf("You must create a writable directory '%s'", $batch['tempDir']));
				}
			}
		}

		$builder->addDefinition($this->prefix('factory'))
			->setType(LoaderFactory::class)
			->setArguments([$loaderFactoryTempPaths, $this->name]);

		if (class_exists(Command::class)) {
			$builder->addDefinition($this->prefix('generateCommand'))
				->setType(GenerateCommand::class);
		}
	}


	/**
	 * @param BatchConfig $config
	 * @throws FileNotFoundException
	 */
	private function addWebLoader(ContainerBuilder $builder, string $name, array $config): void
	{
		$filesServiceName = $this->prefix($name . 'Files');

		$files = $builder->addDefinition($filesServiceName)
			->setType(FileCollection::class)
			->setArguments([$config['sourceDir']]);

		foreach ($this->findFiles($config['files'], $config['sourceDir']) as $file) {
			$files->addSetup('addFile', [$file]);
		}

		foreach ($this->findFiles($config['watchFiles'], $config['sourceDir']) as $file) {
			$files->addSetup('addWatchFile', [$file]);
		}

		$compiler = $builder->addDefinition($this->prefix($name . 'Compiler'))
			->setType(WebloaderCompiler::class)
			->setArguments([
				'@' . $filesServiceName,
				$config['namingConvention'],
				$config['tempDir'],
				$name,
			]);

		$compiler
			->addSetup('setAsync', [$config['async']])
			->addSetup('setDefer', [$config['defer']])
			->addSetup('setModule', [$config['module']])
			->addSetup('setNonce', [$config['nonce']])
			->addSetup('setAbsoluteUrl', [$config['absoluteUrl']]);

		if ($builder->hasDefinition($this->prefix('tracyPanel'))) {
			$compiler->addSetup('@' . $this->prefix('tracyPanel') . '::addLoader', [
				$name,
				'@' . $this->prefix($name . 'Compiler'),
			]);
		}

		foreach ($config['filters'] as $filter) {
			$compiler->addSetup('addFilter', [$filter]);
		}

		foreach ($config['fileFilters'] as $filter) {
			$compiler->addSetup('addFileFilter', [$filter]);
		}

		if ($config['debug']) {
			$compiler->addSetup('enableDebugging');
		}

		$compiler->addSetup('setCheckLastModified', [$config['checkLastModified']]);

		// metadata of the generated files (e.g. LESS/SCSS imports for the Tracy panel) belong to the private temp
		$tempDir = $builder->parameters['tempDir'] ?? null;
		if (is_string($tempDir)) {
			$compiler->addSetup('setMetadataDir', [$tempDir . '/webloader']);
		}
	}


	public function install(Configurator $configurator): void
	{
		$configurator->onCompile[] = function (Configurator $configurator, Compiler $compiler): void {
			$compiler->addExtension(self::EXTENSION_NAME, $this);
		};
	}


	/**
	 * @param array<mixed> $filesConfig paths, or Finder definitions {files: masks, in|from: dir, exclude: masks}
	 * @return list<string>
	 * @throws FileNotFoundException
	 * @throws CompilationException
	 */
	private function findFiles(array $filesConfig, string $sourceDir): array
	{
		$normalizedFiles = [];

		foreach ($filesConfig as $file) {
			if (is_string($file)) {
				$this->checkFileExists($file, $sourceDir);
				$normalizedFiles[] = $file;
				continue;
			}

			if (!is_array($file) || !isset($file['files']) || !(isset($file['in']) || isset($file['from']))) {
				throw new CompilationException(sprintf(
					'A file must be a path or {files: masks, in|from: directory}, %s given.',
					json_encode($file),
				));
			}

			$finder = Finder::findFiles($this->toMasks($file['files']));

			if (isset($file['exclude'])) {
				$finder->exclude($this->toMasks($file['exclude']));
			}

			$isRecursive = !isset($file['in']);
			$dir = $isRecursive ? $file['from'] : $file['in'];
			if (!is_string($dir)) {
				throw new CompilationException(sprintf('Directory of a Finder definition must be a string, %s given.', get_debug_type($dir)));
			}

			$dir = is_dir($dir) ? $dir : $sourceDir . DIRECTORY_SEPARATOR . $dir;
			$isRecursive ? $finder->from($dir) : $finder->in($dir);

			$foundFiles = [];
			foreach ($finder as $foundFile) {
				$foundFiles[] = $foundFile->getPathname();
			}

			natsort($foundFiles);
			array_push($normalizedFiles, ...$foundFiles);
		}

		return $normalizedFiles;
	}


	/**
	 * @return string|list<string>
	 * @throws CompilationException
	 */
	private function toMasks(mixed $masks): string|array
	{
		if (is_string($masks)) {
			return $masks;
		}

		if (is_array($masks) && array_is_list($masks) && array_filter($masks, is_string(...)) === $masks) {
			return $masks;
		}

		throw new CompilationException(sprintf('Finder masks must be a string or a list of strings, %s given.', json_encode($masks)));
	}


	protected function checkFileExists(string $file, string $sourceDir): void
	{
		if (!$this->fileExists($file)) {
			$tmp = rtrim($sourceDir, '/\\') . DIRECTORY_SEPARATOR . $file;
			if (!$this->fileExists($tmp)) {
				throw new FileNotFoundException(sprintf("Neither '%s' or '%s' was found", $file, $tmp));
			}
		}
	}


	/**
	 * Some servers seem to have problems under cron user with open_basedir restriction when using relative paths
	 */
	protected function fileExists(string $file): bool
	{
		$file = realpath($file);

		if ($file === false) {
			$file = '';
		}

		return file_exists($file);
	}


	private function extractBatchesFromExtensions(): void
	{
		/** @var array<IWebloaderAssetProvider> $batchProviders */
		$batchProviders = $this->compiler->getExtensions(IWebloaderAssetProvider::class);

		if (empty($batchProviders)) {
			return;
		}

		$schemaProcessor = new Processor;

		foreach ($batchProviders as $batchProvider) {
			$assets = $batchProvider->getWebloaderAssets();

			$unsupported = array_diff(array_keys($assets), ['css', 'js']);
			if ($unsupported !== []) {
				throw new CompilationException(sprintf(
					"Asset provider %s may define only 'css' and 'js' batches, '%s' given; defaults belong to the application config.",
					$batchProvider::class,
					implode("', '", $unsupported),
				));
			}

			// normalized the same way as the batches from the application config
			$normalized = $this->normalizeConfig($schemaProcessor->process($this->getConfigSchema(), $assets));

			foreach (['css', 'js'] as $type) {
				foreach ($normalized[$type] ?? [] as $name => $batch) {
					$this->batchCollection->addBatch($type, $name, $batch);
				}
			}
		}
	}


	/**
	 * @param Config $config
	 * @throws BatchAlreadyExistsException
	 */
	private function extractNormalBatches(array $config): void
	{
		foreach (['css', 'js'] as $type) {
			foreach ($config[$type] ?? [] as $name => $batch) {
				$this->batchCollection->addBatch($type, $name, $batch);
			}
		}
	}


	/**
	 * Converts the config processed by the schema to arrays.
	 * @return Config
	 */
	private function normalizeConfig(mixed $config): array
	{
		/** @var Config $normalized the shape is guaranteed by getConfigSchema() */
		$normalized = json_decode((string) json_encode($config), true);
		return $normalized;
	}
}
