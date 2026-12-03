<?php
declare(strict_types=1);

namespace WebLoader\Filter;

use Less_Parser;
use Nette\SmartObject;
use WebLoader\Compiler;

/**
 * Less CSS filter
 *
 * @author Jan Marek
 * @license MIT
 */
class LessFilter
{
	use SmartObject;

	private function getLessParser(): Less_Parser
	{
		return new Less_Parser;
	}


	public function __invoke(string $code, Compiler $loader, string $file): string
	{
		if (pathinfo($file, PATHINFO_EXTENSION) === 'less') {
			// compile the given code, which previous file filters may have changed, not the file on disk
			$parser = $this->getLessParser();
			$parser->SetImportDirs([dirname($file) . '/' => '']);
			$parser->parse($code);
			return $parser->getCss();
		}

		return $code;
	}
}
