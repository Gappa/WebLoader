<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\Contract\IFileFilter;
use WebLoader\Contract\IFilter;
use WebLoader\DefaultOutputNamingConvention;
use WebLoader\Exception\InvalidArgumentException;
use WebLoader\FileCollection;
use WebLoader\Filter;


class FilterInterfacesTest extends TestCase
{
	/** @return iterable<string, array{object, bool}> filter, usable as a filter of the joined content */
	public static function provideFilters(): iterable
	{
		yield 'CssMinFilter' => [new Filter\CssMinFilter, true];
		yield 'JsMinFilter' => [new Filter\JsMinFilter, true];
		yield 'VariablesFilter' => [new Filter\VariablesFilter, true];
		yield 'CssUrlsFilter' => [new Filter\CssUrlsFilter(__DIR__), false];
		yield 'LessFilter' => [new Filter\LessFilter, false];
		yield 'LessBinFilter' => [new Filter\LessBinFilter, false];
		yield 'ScssFilter' => [new Filter\ScssFilter, false];
		yield 'StylusFilter' => [new Filter\StylusFilter, false];
		yield 'TypeScriptFilter' => [new Filter\TypeScriptFilter, false];
	}


	#[DataProvider('provideFilters')]
	public function testInterfaces(object $filter, bool $isFilter): void
	{
		$this->assertInstanceOf(IFileFilter::class, $filter, 'Every built-in filter can filter single files.');
		$this->assertSame($isFilter, $filter instanceof IFilter);
	}


	#[DataProvider('provideFilters')]
	public function testAddFilter(object $filter, bool $isFilter): void
	{
		$this->assertTrue(is_callable($filter));
		$compiler = new Compiler(new FileCollection(__DIR__), new DefaultOutputNamingConvention, __DIR__ . '/../temp', 'test');

		if (!$isFilter) {
			$this->expectException(InvalidArgumentException::class);
			$this->expectExceptionMessage($filter::class . ' filters single files and needs the file name');
		}

		$compiler->addFilter($filter);
		$this->assertSame([$filter], $compiler->getFilters());
	}


	public function testCallablesStillWork(): void
	{
		$compiler = new Compiler(new FileCollection(__DIR__), new DefaultOutputNamingConvention, __DIR__ . '/../temp', 'test');
		$compiler->addFilter(fn(string $code): string => strtoupper($code));
		$compiler->addFileFilter(fn(string $code, Compiler $compiler, string $file): string => $code);

		$this->assertCount(1, $compiler->getFilters());
		$this->assertCount(1, $compiler->getFileFilters());
	}
}
