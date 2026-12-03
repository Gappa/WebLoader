<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WebLoader\Compiler;
use WebLoader\Filter\LessBinFilter;
use WebLoader\Filter\Process;


class ProcessTest extends TestCase
{
	public function testStdinAndStdout(): void
	{
		$this->assertSame("HELLO\n", Process::run($this->php('echo strtoupper(stream_get_contents(STDIN));'), 'hello'));
	}


	public function testLargeOutputDoesNotBlock(): void
	{
		// more than a pipe buffer to stderr first, then stdout; with pipes read one after another this hangs
		$input = str_repeat('a', 1_000_000);
		$output = Process::run(
			$this->php('$in = stream_get_contents(STDIN); fwrite(STDERR, str_repeat("e", 500000)); echo strlen($in);'),
			$input,
		);
		$this->assertSame((string) (strlen($input) + strlen(PHP_EOL)), $output);
	}


	public function testFailureThrowsWithStderr(): void
	{
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('broken');
		$this->expectExceptionCode(3);
		Process::run($this->php('fwrite(STDERR, "broken"); exit(3);'));
	}


	public function testLessBinFilterPassesEnvironment(): void
	{
		$env = $_ENV;
		$_ENV = []; // as with the common variables_order=GPCS
		try {
			// LessBinFilter runs "{bin} -", the trailing "-" is passed to the script as an argument
			$filter = new LessBinFilter($this->php('echo getenv("PATH");') . ' --');
		} finally {
			$_ENV = $env;
		}

		$output = $filter('', Mockery::mock(Compiler::class), __DIR__ . '/../fixtures/style.less');
		$this->assertSame((string) getenv('PATH'), $output);
	}


	private function php(string $code): string
	{
		return escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code);
	}
}
