<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Mockery;
use Nette\DI\Container;
use Nette\Http\IRequest;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\FileCollection;
use WebLoader\Nette\CssLoader;
use WebLoader\Nette\LoaderFactory;


class WebLoaderTest extends TestCase
{
	private Compiler $compiler;
	private LoaderFactory $factory;


	protected function setUp(): void
	{
		$files = new FileCollection(__DIR__ . '/../fixtures');
		$files->addFile('style.css');
		$this->compiler = Compiler::createCssCompiler($files, __DIR__ . '/../temp', 'cssTest');

		$this->factory = new LoaderFactory(
			[],
			'webloader',
			Mockery::mock(IRequest::class),
			Mockery::mock(Container::class),
		);
	}


	protected function tearDown(): void
	{
		foreach (glob(__DIR__ . '/../temp/*.css') ?: [] as $file) {
			unlink($file);
		}
	}


	public function testLinkIsRenderedOncePerRequest(): void
	{
		$this->assertStringContainsString('<link', $this->render('render'));
		$this->assertSame('', $this->render('render'), 'Another component must not print the same batch again.');
		$this->assertSame('', $this->render('renderInline'));
	}


	public function testUrlIsAlwaysRendered(): void
	{
		$this->assertStringStartsWith('/webtemp/', $this->render('renderUrl'));
		$this->assertStringStartsWith('/webtemp/', $this->render('renderUrl'));
	}


	public function testUrlDoesNotBlockLink(): void
	{
		$this->render('renderUrl');
		$this->assertStringContainsString('<link', $this->render('render'));
	}


	public function testUrlAfterLink(): void
	{
		$this->render('render');
		$this->assertStringStartsWith('/webtemp/', $this->render('renderUrl'));
	}


	public function testRenderUrlDoesNotChangeRenderMode(): void
	{
		$loader = new CssLoader($this->compiler, $this->factory, '/webtemp', false);

		ob_start();
		$loader->renderUrl();
		ob_end_clean();

		ob_start();
		$loader->render();
		$this->assertStringContainsString('<link', (string) ob_get_clean(), 'render() must still render a link.');
	}


	/** Renders a new loader instance, as each component in a request has its own one */
	private function render(string $method): string
	{
		$loader = new CssLoader($this->compiler, $this->factory, '/webtemp', false);
		ob_start();
		$loader->$method();
		return (string) ob_get_clean();
	}
}
