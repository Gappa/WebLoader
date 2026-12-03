<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;


/**
 * Bundles JavaScript and TypeScript files with esbuild (https://esbuild.github.io): resolves their
 * `import`s, also from node_modules, and optionally minifies them. The imported files are reported
 * to the compiler as dependencies.
 */
class EsbuildFilter implements IFileFilter
{
	/** esbuild loaders by the file extension */
	private const Loaders = [
		'js' => 'js',
		'mjs' => 'js',
		'cjs' => 'js',
		'jsx' => 'jsx',
		'ts' => 'ts',
		'mts' => 'ts',
		'cts' => 'ts',
		'tsx' => 'tsx',
	];

	/** @var array<string, string> */
	private array $env;


	/**
	 * @param array<string, string> $env
	 */
	public function __construct(
		/** @var string path to the esbuild binary */
		private string $bin = 'esbuild',
		/** @var bool include the imported files; when false, the file is only transformed (and minified) */
		private bool $bundle = true,
		private bool $minify = false,
		/** @var ?string iife, esm or cjs; when bundling, esbuild uses iife by default */
		private ?string $format = null,
		private string $target = 'es2020',
		/** @var list<string> other command line options, e.g. ['--sourcemap=inline', '--external:jquery'] */
		private array $options = [],
		array $env = [],
	) {
		$this->env = $env + getenv(); // $_ENV is empty with the common variables_order=GPCS
		unset($this->env['argv'], $this->env['argc']);
	}


	public function __invoke(string $code, Compiler $compiler, string $file): string
	{
		$loader = self::Loaders[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
		if ($loader === null) {
			return $code;
		}

		$dir = dirname($file);
		// the code comes from stdin (previous file filters may have changed it), the imports are resolved
		// from the directory of the file; the output and the metafile go to a temporary directory
		$tempDir = sys_get_temp_dir() . '/webloader-esbuild-' . bin2hex(random_bytes(8));
		FileSystem::createDir($tempDir);
		$args = [
			'--sourcefile=' . basename($file),
			'--loader=' . $loader,
			'--target=' . $this->target,
			'--charset=utf8',
			'--log-level=warning',
		];
		if ($this->bundle) {
			// the metafile with the imports needs an output file, without bundling the output is on stdout
			$args[] = '--bundle';
			$args[] = '--outfile=' . $tempDir . '/out.js';
			$args[] = '--metafile=' . $tempDir . '/meta.json';
		}

		if ($this->minify) {
			$args[] = '--minify';
		}

		if ($this->format !== null) {
			$args[] = '--format=' . $this->format;
		}

		$cmd = $this->bin . ' ' . implode(' ', array_map(escapeshellarg(...), [...$args, ...$this->options]));

		try {
			$output = Process::run($cmd, $code, $dir, $this->env);
			if ($this->bundle) {
				$output = FileSystem::read($tempDir . '/out.js');
				foreach ($this->getInputs($tempDir . '/meta.json') as $input) {
					$path = $dir . '/' . $input;
					if (is_file($path)) { // skips the stdin and virtual modules
						$compiler->addDependency($path);
					}
				}
			}
		} finally {
			FileSystem::delete($tempDir);
		}

		return $output;
	}


	/** @return list<string> paths of the input files, relative to the working directory */
	private function getInputs(string $metafile): array
	{
		$meta = Json::decode(FileSystem::read($metafile), forceArrays: true);
		$inputs = is_array($meta) && is_array($meta['inputs'] ?? null) ? $meta['inputs'] : [];
		return array_values(array_filter(array_keys($inputs), is_string(...)));
	}
}
