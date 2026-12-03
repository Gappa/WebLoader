<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\Filter\TypeScriptFilter;


class TypeScriptFilterTest extends TestCase
{
	private string $source;


	protected function setUp(): void
	{
		$this->source = __DIR__ . '/../temp/script.ts';
		file_put_contents($this->source, 'let a: number = 1;');
	}


	protected function tearDown(): void
	{
		@unlink($this->source);
		@unlink(__DIR__ . '/../temp/script.js');
	}


	public function testCompilesToTemporaryFile(): void
	{
		// a fake tsc writing its arguments into the --outFile file
		$script = '$i = array_search("--outFile", $argv, true);'
			. 'if ($i === false) { fwrite(STDERR, "no --outFile"); exit(1); }'
			. 'file_put_contents($argv[$i + 1], json_encode(array_slice($argv, 1)));';
		$filter = new TypeScriptFilter(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' --');

		$args = json_decode($filter('', Mockery::mock(Compiler::class), $this->source), true);

		$this->assertIsArray($args);
		$this->assertSame($this->source, $args[0]);
		$this->assertSame(['--target', 'ES2020'], array_slice($args, 1, 2));
		$this->assertFileDoesNotExist(__DIR__ . '/../temp/script.js', 'Nothing may be written next to the source.');
		$this->assertIsString($args[4]);
		$this->assertFileDoesNotExist($args[4], 'The temporary output must be removed.');
	}
}
