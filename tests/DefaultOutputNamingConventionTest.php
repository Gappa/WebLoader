<?php
declare(strict_types=1);

namespace WebLoader\Test;

use Mockery;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\DefaultOutputNamingConvention;
use WebLoader\FileCollection;

/**
 * DefaultOutputNamingConvention test
 *
 * @author Jan Marek
 */
class DefaultOutputNamingConventionTest extends TestCase
{

	private DefaultOutputNamingConvention $object;
	private FileCollection $collection;
	protected Compiler $compiler;


	protected function setUp(): void
	{
		$this->object = new DefaultOutputNamingConvention();
		$this->collection = new FileCollection(__DIR__ . '/fixtures');
		$this->compiler = Mockery::mock(Compiler::class);
		$this->compiler->shouldReceive('getFileCollection')->andReturn($this->collection);
	}


	protected function tearDown(): void
	{
		@unlink(__DIR__ . '/temp/watched.less');
	}


	public function testWatchFileChangesName(): void
	{
		$files = [__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'a.txt'];
		$watched = __DIR__ . '/temp/watched.less';
		file_put_contents($watched, '@color: red;');
		touch($watched, 1_000_000_000);

		$name = $this->object->getFilename($files, $this->compiler);
		$this->collection->addWatchFile($watched);
		$withWatch = $this->object->getFilename($files, $this->compiler);
		$this->assertNotSame($name, $withWatch, 'Adding a watch file must change the name.');

		touch($watched, 1_000_000_100); // e.g. an imported partial was edited
		$this->assertNotSame($withWatch, $this->object->getFilename($files, $this->compiler), 'Changed watch file must change the name.');
	}


	public function testMultipleFiles(): void
	{
		$files = [
			__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'a.txt',
			__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'b.txt',
		];

		$name = $this->object->getFilename($files, $this->compiler);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $name);

		// another hash
		$files[] = __DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'c.txt';
		$name2 = $this->object->getFilename($files, $this->compiler);
		$this->assertNotEquals($name, $name2, 'Different file lists results to same filename.');
	}


	public function testOneFile(): void
	{
		$files = [
			__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'a.txt',
		];

		$name = $this->object->getFilename($files, $this->compiler);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $name);
	}


	public function testCssConvention(): void
	{
		$files = [
			__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'a.txt',
		];

		$name = DefaultOutputNamingConvention::createCssConvention()->getFilename($files, $this->compiler);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{12}.css$/', $name);
	}


	public function testJsConvention(): void
	{
		$files = [
			__DIR__ . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'a.txt',
		];

		$name = DefaultOutputNamingConvention::createJsConvention()->getFilename($files, $this->compiler);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{12}.js$/', $name);
	}
}
