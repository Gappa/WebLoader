<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;


/**
 * Less CSS filter
 *
 * @author Jan Tvrdík
 * @license MIT
 */
class LessBinFilter implements IFileFilter
{
	/** @var array<string, string> */
	private array $env;


	/** @param array<string, string> $env */
	public function __construct(
		private string $bin = 'lessc',
		array $env = [],
	) {
		$this->env = $env + getenv(); // $_ENV is empty with the common variables_order=GPCS
		unset($this->env['argv'], $this->env['argc']);
	}


	/**
	 * Invoke filter
	 */
	public function __invoke(string $code, Compiler $compiler, string $file): string
	{
		if (pathinfo($file, PATHINFO_EXTENSION) === 'less') {
			$code = Process::run("{$this->bin} -", $code, dirname($file), $this->env);
		}

		return $code;
	}
}
