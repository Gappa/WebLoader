<?php

declare(strict_types=1);

namespace WebLoader\Test\Filter;

use Mockery;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WebLoader\Compiler;
use WebLoader\FileCollection;
use WebLoader\Filter\EsbuildFilter;


class EsbuildFilterTest extends TestCase
{
	private string $dir;


	protected function setUp(): void
	{
		$this->dir = __DIR__ . '/../temp/esbuild';
		FileSystem::write("$this->dir/main.js", "import { greet } from './lib/greet.js';\ngreet('world');\n");
		FileSystem::write("$this->dir/lib/greet.js", "export function greet(name) { console.log('Hello, ' + name); }\n");
	}


	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
	}


	public function testOtherFilesAreKept(): void
	{
		$filter = new EsbuildFilter('/nonexistent/esbuild');

		$this->assertSame('a { color: red }', $filter('a { color: red }', Mockery::mock(Compiler::class), 'style.css'));
	}


	public function testArgumentsAndDependencies(): void
	{
		// a fake esbuild writing its arguments as the output and a metafile with the imports
		$script = <<<'PHP'
			$args = array_slice($argv, 1);
			$option = fn($name) => substr((string) current(preg_grep("~^--$name=~", $args)), strlen($name) + 3);
			file_put_contents($option('outfile'), json_encode(['args' => $args, 'stdin' => stream_get_contents(STDIN)]));
			file_put_contents($option('metafile'), json_encode(['inputs' => ['lib/greet.js' => [], 'main.js' => [], '<stdin>' => []]]));
			PHP;
		$bin = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' --';
		$filter = new EsbuildFilter($bin, minify: true, format: 'esm', options: ['--external:jquery']);

		$compiler = Mockery::mock(Compiler::class);
		$compiler->shouldReceive('addDependency')->once()->with("$this->dir/lib/greet.js");
		$compiler->shouldReceive('addDependency')->once()->with("$this->dir/main.js"); // dropped by the compiler as a source

		$output = json_decode($filter('changed by a previous filter', $compiler, "$this->dir/main.js"), true);

		$this->assertIsArray($output);
		$this->assertSame("changed by a previous filter\n", $output['stdin'], 'The given code is compiled, not the file.');
		$this->assertIsArray($output['args']);
		foreach (['--sourcefile=main.js', '--loader=js', '--target=es2020', '--bundle', '--minify', '--format=esm', '--external:jquery'] as $arg) {
			$this->assertContains($arg, $output['args']);
		}

		$this->assertSame([], glob(sys_get_temp_dir() . '/webloader-esbuild-*'), 'The temporary directory must be removed.');
	}


	public function testBundle(): void
	{
		$compiler = $this->createCompiler(new EsbuildFilter($this->getBinary()));

		$file = $compiler->generate();

		$this->assertNotNull($file);
		$output = FileSystem::read($file->getPath());
		$this->assertStringContainsString("console.log('Hello, ' + name)", str_replace('"', "'", $output));
		$this->assertStringNotContainsString('import', $output);
		$this->assertSame([(string) realpath("$this->dir/lib/greet.js")], $file->getDependencies());
	}


	public function testMinifyWithoutBundle(): void
	{
		FileSystem::write("$this->dir/main.js", "function globalHelper(first, second) {\n\treturn first + second;\n}\n");
		$compiler = $this->createCompiler(new EsbuildFilter($this->getBinary(), bundle: false, minify: true));

		$output = FileSystem::read($compiler->generate()?->getPath() ?? '');

		// not wrapped in a function, a classic script keeps its globals
		$this->assertStringContainsString('function globalHelper(', $output);
		$this->assertStringNotContainsString("\treturn", $output);
	}


	public function testUnresolvedImportThrows(): void
	{
		FileSystem::write("$this->dir/main.js", "import './missing.js';\n");
		$compiler = $this->createCompiler(new EsbuildFilter($this->getBinary()));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not resolve "./missing.js"');
		$compiler->generate();
	}


	private function createCompiler(EsbuildFilter $filter): Compiler
	{
		$files = new FileCollection($this->dir);
		$files->addFile('main.js');
		$compiler = Compiler::createJsCompiler($files, $this->dir, 'esbuild');
		$compiler->addFileFilter($filter);
		return $compiler;
	}


	private function getBinary(): string
	{
		$bin = getenv('ESBUILD_BINARY') ?: 'esbuild';
		exec(escapeshellarg($bin) . ' --version 2>/dev/null', $output, $code);
		if ($code !== 0) {
			$this->markTestSkipped('esbuild is not installed, set ESBUILD_BINARY to its path.');
		}

		return escapeshellarg($bin);
	}
}
