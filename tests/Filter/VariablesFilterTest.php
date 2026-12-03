<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use PHPUnit\Framework\TestCase;
use WebLoader\Filter\VariablesFilter;


class VariablesFilterTest extends TestCase
{
	private VariablesFilter $object;


	protected function setUp(): void
	{
		$this->object = new VariablesFilter([
			'foo' => 'bar',
		]);
	}


	public function testReplace(): void
	{
		$this->object->bar = 'baz';

		$filter = $this->object;

		$code = 'a tak sel {{$foo}} za {{$bar}}em a potkali druheho {{$foo}}';

		$filtered = $filter($code);

		$this->assertEquals('a tak sel bar za bazem a potkali druheho bar', $filtered);
	}


	public function testDelimiters(): void
	{
		$this->object->setDelimiter('[', ']');
		$this->assertEquals('bar', ($this->object)('[foo]'));
	}


	public function testVariablesNamedAsInternalProperties(): void
	{
		$filter = new VariablesFilter([
			'variables' => 'a',
			'startVariable' => 'b',
			'endVariable' => 'c',
		]);
		$this->assertSame('a b c', $filter('{{$variables}} {{$startVariable}} {{$endVariable}}'));
	}
}
