<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;
use WebLoader\Exception\WebLoaderException;


/**
 * TypeScript filter
 *
 * @author Jan Tvrdík
 * @license MIT
 */
class TypeScriptFilter implements IFileFilter
{
	/** @var array<string, string> */
	private array $env;


	/**
	 * @param array<string, string> $env
	 */
	public function __construct(
		private string $bin = 'tsc',
		array $env = [],
		/** @var string ECMAScript version of the output, see `tsc --target` */
		private string $target = 'ES2020',
	) {
		$this->env = $env + getenv(); // $_ENV is empty with the common variables_order=GPCS
		unset($this->env['argv'], $this->env['argc']);
	}


	public function __invoke(string $code, Compiler $compiler, ?string $file = null): string
	{
		$file = (string) $file;

		if (pathinfo($file, PATHINFO_EXTENSION) === 'ts') {
			// tsc cannot read stdin, so the file itself is compiled; the output goes to a temporary
			// file instead of the .js next to the source, which could overwrite a real file
			$base = tempnam(sys_get_temp_dir(), 'webloader-ts-');
			if ($base === false) {
				throw new WebLoaderException('Unable to create a temporary file for the TypeScript output.');
			}

			$out = $base . '.js';
			$cmd = sprintf(
				'%s %s --target %s --outFile %s',
				$this->bin,
				escapeshellarg($file),
				escapeshellarg($this->target),
				escapeshellarg($out),
			);
			try {
				Process::run($cmd, null, null, $this->env);
				$code = (string) file_get_contents($out);
			} finally {
				@unlink($out); // @ - may not exist when tsc failed
				@unlink($base); // the empty file created by tempnam()
			}
		}

		return $code;
	}
}
