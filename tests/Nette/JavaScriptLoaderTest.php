<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Mockery;
use Nette\DI\Container;
use Nette\Http\IRequest;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\File;
use WebLoader\FileCollection;
use WebLoader\Nette\JavaScriptLoader;
use WebLoader\Nette\LoaderFactory;


class JavaScriptLoaderTest extends TestCase
{
	private Compiler $compiler;
	private JavaScriptLoader $loader;
	private File $file;


	protected function setUp(): void
	{
		$files = new FileCollection(__DIR__ . '/../fixtures');
		$files->addFile('dir/one.js');
		$this->compiler = Compiler::createJsCompiler($files, __DIR__ . '/../temp', 'jsTest');

		$container = Mockery::mock(Container::class);
		$container->shouldReceive('getByType')->with(IRequest::class)->andReturn(Mockery::mock(IRequest::class));
		$this->loader = new JavaScriptLoader($this->compiler, new LoaderFactory([], 'webloader', $container), '/webtemp', false);
		$this->file = new File(__DIR__ . '/../fixtures/dir/one.js', [], [], 'hash');
	}


	public function testClassicScript(): void
	{
		$this->compiler->setDefer(true);

		$this->assertSame('<script defer src="/webtemp/one.js"></script>', (string) $this->loader->getElement($this->file));
		$this->assertStringStartsWith('<script>', (string) $this->loader->getInlineElement($this->file));
	}


	public function testModule(): void
	{
		$this->compiler->setModule(true);
		$this->compiler->setDefer(true); // implied by the module

		$this->assertSame('<script type="module" src="/webtemp/one.js"></script>', (string) $this->loader->getElement($this->file));
		$this->assertStringStartsWith('<script type="module">', (string) $this->loader->getInlineElement($this->file));
	}
}
