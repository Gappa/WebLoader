<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use ScssPhp\ScssPhp\Compiler as ScssCompiler;
use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;


final class ScssFilter implements IFileFilter
{
	private function getCompiler(): ScssCompiler
	{
		return new ScssCompiler;
	}


	public function __invoke(string $code, Compiler $compiler, string $file): string
	{
		if (pathinfo($file, PATHINFO_EXTENSION) === 'scss') {
			$scss = $this->getCompiler();
			$scss->setImportPaths([pathinfo($file, PATHINFO_DIRNAME) . '/']);
			$result = $scss->compileString($code);
			foreach ($result->getIncludedFiles() as $import) {
				// file:///path or file:///C:/path
				$path = str_starts_with($import, 'file://') ? rawurldecode(substr($import, 7)) : $import;
				$compiler->addDependency(preg_match('~^/[A-Za-z]:/~', $path) ? substr($path, 1) : $path);
			}

			return $result->getCss();
		}

		return $code;
	}
}
