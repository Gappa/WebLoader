<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use Less_Parser;
use Nette\SmartObject;
use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;


/**
 * Less CSS filter
 *
 * @author Jan Marek
 * @license MIT
 */
class LessFilter implements IFileFilter
{
	use SmartObject;

	/** @param array<string, mixed> $options */
	private function getLessParser(array $options = []): Less_Parser
	{
		return new Less_Parser($options);
	}


	public function __invoke(string $code, Compiler $compiler, string $file): string
	{
		if (pathinfo($file, PATHINFO_EXTENSION) === 'less') {
			// compile the given code, which previous file filters may have changed, not the file on disk
			$parser = $this->getLessParser(['import_dirs' => [dirname($file) . '/' => '']]);
			$parser->parse($code);
			$css = $parser->getCss();
			foreach ($parser->getParsedFiles() as $import) {
				$compiler->addDependency($import);
			}

			return $css;
		}

		return $code;
	}
}
