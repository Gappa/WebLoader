<?php

declare(strict_types=1);

namespace WebLoader\Contract;

use WebLoader\Compiler;


/**
 * Filter of the joined content of a batch (`filters` in the config, Compiler::addFilter()).
 * Any callable with this signature works too, the interface is optional.
 */
interface IFilter
{
	function __invoke(string $code, Compiler $compiler): string;
}
