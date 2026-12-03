<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\Filter\CssUrlsFilter;


class CssUrlsFilterTest extends TestCase
{
	private CssUrlsFilter $object;


	protected function setUp(): void
	{
		$this->object = new CssUrlsFilter(__DIR__ . '/..');
	}


	public function testCannonicalizePath(): void
	{
		$path = $this->object->cannonicalizePath('/prase/./dobytek/../ale/nic.jpg');
		$this->assertEquals('/prase/ale/nic.jpg', $path);
	}


	public function testAbsolutizeAbsolutized(): void
	{
		$cssPath = __DIR__ . '/../fixtures/style.css';

		$url = 'http://image.com/image.jpg';
		$this->assertEquals($url, $this->object->absolutizeUrl($url, '\'', $cssPath));

		$abs = '/images/img.png';
		$this->assertEquals($abs, $this->object->absolutizeUrl($abs, '\'', $cssPath));
	}


	public function testAbsolutize(): void
	{
		$cssPath = __DIR__ . '/../fixtures/style.css';

		$this->assertEquals(
			'/images/image.png',
			$this->object->absolutizeUrl('./../images/image.png', '\'', $cssPath)
		);

		$this->assertEquals(
			'/images/path/to/image.png',
			$this->object->absolutizeUrl('./../images/path/./to/image.png', '\'', $cssPath)
		);
	}


	public function testAbsolutizeOutsideOfDocRoot(): void
	{
		$path = './../images/image.png';
		$existingPath = __DIR__ . '/../../Compiler.php';
		$this->assertEquals($path, $this->object->absolutizeUrl($path, '\'', $existingPath));
	}


	public function testFragmentIsKept(): void
	{
		$cssPath = __DIR__ . '/../fixtures/style.css';
		$this->assertEquals('#gradient', $this->object->absolutizeUrl('#gradient', '', $cssPath));

		$compiler = Mockery::mock(Compiler::class);
		$this->assertEquals(
			"a{fill:url('#gradient')} b{background:url('/fixtures/img/x.png')}",
			($this->object)('a{fill:url(#gradient)} b{background:url(img/x.png)}', $compiler, $cssPath),
		);
	}
}
