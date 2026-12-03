<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\Filter\StylusFilter;


class StylusFilterTest extends TestCase
{
	public function testIncludeDirIsEscaped(): void
	{
		// a fake stylus binary printing its arguments
		$bin = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('echo json_encode(array_slice($argv, 1));') . ' --';
		$filter = new StylusFilter($bin);

		$dir = '/tmp/dir with space;echo injected';
		$output = $filter('', Mockery::mock(Compiler::class), $dir . '/style.styl');

		$this->assertSame(['-I', $dir], json_decode($output, true));
	}
}
