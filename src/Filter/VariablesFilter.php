<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;
use WebLoader\Contract\IFilter;
use WebLoader\Exception\InvalidArgumentException;


/**
 * Variables filter for WebLoader
 *
 * @author Jan Marek
 * @license MIT
 */
class VariablesFilter implements IFilter, IFileFilter
{
	private string $startVariable = '{{$';
	private string $endVariable = '}}';


	public function __construct(
		/** @var array<string, string> */
		private array $variables = [],
	) {
	}


	public function setDelimiter(string $start, string $end): self
	{
		$this->startVariable = $start;
		$this->endVariable = $end;
		return $this;
	}


	public function __invoke(string $code, ?Compiler $compiler = null, ?string $file = null): string
	{
		$start = $this->startVariable;
		$end = $this->endVariable;

		$variables = array_map(fn($key) => $start . $key . $end, array_keys($this->variables));

		$values = array_values($this->variables);

		return str_replace($variables, $values, $code);
	}


	/**
	 * Magic set variable, do not call directly
	 */
	public function __set(string $name, string $value): void
	{
		$this->variables[$name] = (string) $value;
	}


	/**
	 * Magic get variable, do not call directly
	 * @throws InvalidArgumentException
	 */
	public function &__get(string $name): string
	{
		if (array_key_exists($name, $this->variables)) {
			return $this->variables[$name];
		} else {
			throw new InvalidArgumentException("Variable '$name' is not set.");
		}
	}
}
