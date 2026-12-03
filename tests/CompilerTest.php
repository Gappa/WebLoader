<?php

declare(strict_types=1);

namespace WebLoader\Test;

use Exception;
use Mockery;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use TypeError;
use WebLoader\Compiler;
use WebLoader\Contract\IFileCollection;
use WebLoader\Contract\IOutputNamingConvention;
use WebLoader\Exception\CompilationException;
use WebLoader\Exception\FileNotFoundException;
use WebLoader\File;
use WebLoader\FileCollection;
use WebLoader\Filter\LessFilter;


/**
 * CompilerTest
 *
 * @author Jan Marek
 */
class CompilerTest extends TestCase
{
	private Compiler $object;


	protected function setUp(): void
	{
		$fileCollection = Mockery::mock(IFileCollection::class);
		$fileCollection->shouldReceive('getFiles')->andReturn([
			__DIR__ . '/fixtures/a.txt',
			__DIR__ . '/fixtures/b.txt',
			__DIR__ . '/fixtures/c.txt',
		]);
		$fileCollection->shouldReceive('getWatchFiles')->andReturn([
			__DIR__ . '/fixtures/a.txt',
			__DIR__ . '/fixtures/b.txt',
			__DIR__ . '/fixtures/c.txt',
		]);

		$convention = Mockery::mock(IOutputNamingConvention::class);
		$convention->shouldReceive('getFilename')->andReturnUsing(
			fn(array $files, Compiler $compiler): string => 'webloader-' . md5((string) json_encode($files)),
		);

		$this->object = new Compiler($fileCollection, $convention, __DIR__ . '/temp', 'test');

		foreach ($this->getTempFiles() as $file) {
			unlink($file);
		}
	}


	/** @return list<string> */
	private function getTempFiles(): array
	{
		$files = glob(__DIR__ . '/temp/webloader-*');

		if ($files === false) {
			return [];
		}

		return $files;
	}


	public function testEmptyFiles(): void
	{
		$this->object->setFileCollection(new FileCollection(''));

		$ret = $this->object->generate();
		$this->assertNull($ret);
		$this->assertCount(0, $this->getTempFiles());
	}


	public function testDeletedWatchFileIsSkipped(): void
	{
		$this->assertSame(
			filemtime(__DIR__ . '/fixtures/a.txt'),
			$this->object->getLastModified([__DIR__ . '/fixtures/a.txt', __DIR__ . '/temp/deleted-watch-file.less']),
		);
	}


	public function testMissingSourceFileThrows(): void
	{
		$source = __DIR__ . '/temp/webloader-source.txt';
		file_put_contents($source, 'x');
		$files = new FileCollection(__DIR__ . '/temp');
		$files->addFile($source);
		$this->object->setFileCollection($files);
		unlink($source); // deleted after the collection was built, e.g. during a deploy

		$this->expectException(FileNotFoundException::class);
		$this->expectExceptionMessage("Unable to read file '$source'.");
		$this->object->generate();
	}


	public function testFileIsReplacedAtomically(): void
	{
		$this->object->enableDebugging(); // regenerate on every call
		$path = $this->generateFile()->getPath();
		clearstatcache();
		$inode = fileinode($path);

		$this->generateFile();
		clearstatcache();

		// a new file renamed over the old one, not the old one rewritten in place
		$this->assertNotSame($inode, fileinode($path));
		$this->assertSame([], glob(__DIR__ . '/temp/*.tmp'), 'No temporary files may be left behind.');
	}


	public function testDependencies(): void
	{
		$metadataDir = __DIR__ . '/temp/metadata';
		$this->object->setMetadataDir($metadataDir);
		$this->object->addFileFilter(function (string $code, Compiler $compiler, string $file): string {
			$compiler->addDependency(__DIR__ . '/fixtures/dir/one.js'); // e.g. an import
			$compiler->addDependency(__DIR__ . '/fixtures/./b.txt'); // a source file is not a dependency
			return $code;
		});

		$file = $this->generateFile();
		$expected = [(string) realpath(__DIR__ . '/fixtures/dir/one.js')];
		$this->assertSame($expected, $file->getDependencies());

		// the next request does not compile the up-to-date file, the dependencies come from the metadata
		$next = new Compiler($this->object->getFileCollection(), $this->object->getOutputNamingConvention(), __DIR__ . '/temp', 'test');
		$next->setMetadataDir($metadataDir);
		$nextFile = $next->generate();
		$this->assertNotNull($nextFile);
		$this->assertSame($expected, $nextFile->getDependencies());

		// the content hash for the URL is kept too, the file does not have to be read in the next request
		$metadata = Json::decode(FileSystem::read($metadataDir . '/' . $file->getFileName() . '.json'), forceArrays: true);
		$this->assertIsArray($metadata);
		$this->assertSame($file->getContentHash(), $metadata['hash'] ?? null);
		file_put_contents($file->getPath(), 'changed outside'); // proves the hash comes from the metadata
		touch($file->getPath(), (int) filemtime(__DIR__ . '/fixtures/a.txt') + 100);
		$nextFile = $next->generate();
		$this->assertNotNull($nextFile);
		$this->assertSame($file->getContentHash(), $nextFile->getContentHash());

		$withoutMetadata = new Compiler($this->object->getFileCollection(), $this->object->getOutputNamingConvention(), __DIR__ . '/temp', 'test');
		$this->assertSame([], $withoutMetadata->generate()?->getDependencies());

		FileSystem::delete($metadataDir);
	}


	public function testImportsInvalidateTheOutput(): void
	{
		$dir = __DIR__ . '/temp/imports';
		FileSystem::write("$dir/main.less", "@import 'partial.less';\na { color: @color; }\n");
		FileSystem::write("$dir/partial.less", '@color: red;');
		touch("$dir/main.less", time() - 100);
		touch("$dir/partial.less", time() - 100);

		$create = function () use ($dir): Compiler {
			$files = new FileCollection($dir);
			$files->addFile('main.less'); // no watchFiles
			$compiler = Compiler::createCssCompiler($files, $dir, 'imports');
			$compiler->addFileFilter(new LessFilter);
			$compiler->setMetadataDir("$dir/metadata");
			return $compiler;
		};

		$file = $create()->generate();
		$this->assertNotNull($file);
		$this->assertStringContainsString('color: red', FileSystem::read($file->getPath()));

		// the next request: only the imported file changed
		FileSystem::write("$dir/partial.less", '@color: blue;');
		touch("$dir/partial.less", time() + 10);
		$file = $create()->generate();

		$this->assertNotNull($file);
		$this->assertStringContainsString('color: blue', FileSystem::read($file->getPath()), 'A changed import must regenerate the output.');

		FileSystem::delete($dir);
	}


	public function testSetOutDir(): void
	{
		$this->expectException(FileNotFoundException::class);
		$this->object->setOutputDir('blablabla');
	}


	public function testGeneratingAndFilters(): void
	{
		$this->object->addFileFilter(fn(string $code): string => strrev($code));
		$this->object->addFileFilter(fn(string $code, Compiler $compiler, string $file): string => pathinfo($file, PATHINFO_FILENAME) . ':' . $code . ',');
		$this->object->addFilter(fn(string $code, Compiler $compiler): string => '-' . $code);
		$this->object->addFilter(fn(string $code): string => $code . $code);

		$expectedContent = '-' . PHP_EOL . 'a:cba,' . PHP_EOL . 'b:fed,' . PHP_EOL
			. 'c:ihg,-' . PHP_EOL . 'a:cba,' . PHP_EOL . 'b:fed,' . PHP_EOL . 'c:ihg,';

		$file = $this->generateFile();

		$this->assertTrue($file->getLastModified() && $file->getLastModified() > 0, 'Generate does not provide last modified timestamp correctly.');

		$content = file_get_contents($this->object->getOutputDir() . '/' . $file->getFileName());

		$this->assertEquals($expectedContent, $content);
	}


	public function testGenerateReturnsSourceFilePaths(): void
	{
		$file = $this->generateFile();

		$this->assertCount(3, $file->getSourceFiles());
		$this->assertFileExists($file->getSourceFiles()[0]);
	}


	public function testFilterMustReturnString(): void
	{
		$this->object->addFilter(fn(string $code): ?string => null);

		$this->expectException(CompilationException::class);
		$this->expectExceptionMessage('Filter #0 of compiler test must return a string, null returned.');
		$this->object->generate();
	}


	public function testFileFilterMustReturnString(): void
	{
		$this->object->addFileFilter(fn(string $code): int => 42);

		$this->expectException(CompilationException::class);
		$this->expectExceptionMessage("File filter #0 for '" . __DIR__ . "/fixtures/a.txt' of compiler test must return a string, int returned.");
		$this->object->generate();
	}


	public function testFilters(): void
	{
		$filter = fn(string $code, Compiler $loader): string => $code . $code;
		$this->object->addFilter($filter);
		$this->object->addFilter($filter);
		$this->assertEquals([$filter, $filter], $this->object->getFilters());
	}


	public function testFileFilters(): void
	{
		$filter = fn(string $code, Compiler $loader, ?string $file = null): string => $code . $code;
		$this->object->addFileFilter($filter);
		$this->object->addFileFilter($filter);
		$this->assertEquals([$filter, $filter], $this->object->getFileFilters());
	}


	public function testNonCallableFilter(): void
	{
		$this->expectException(TypeError::class);
		$this->object->addFilter(4);
	}


	public function testNonCallableFileFilter(): void
	{
		$this->expectException(TypeError::class);
		$this->object->addFileFilter(4);
	}


	private function generateFile(): File
	{
		$file = $this->object->generate() ?? throw new Exception('Should not be empty');


		return $file;
	}
}
