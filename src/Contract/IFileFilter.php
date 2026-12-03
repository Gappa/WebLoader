<?php

declare(strict_types=1);

namespace WebLoader\Contract;

use WebLoader\Compiler;


/**
 * Filter of each file of a batch (`fileFilters` in the config, Compiler::addFileFilter()).
 * Any callable with this signature works too, the interface is optional.
 */
interface IFileFilter
{
	function __invoke(string $code, Compiler $compiler, string $file): string;
}
