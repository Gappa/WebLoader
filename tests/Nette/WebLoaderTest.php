<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette;

use Mockery;
use Nette\DI\Container;
use Nette\Http\IRequest;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\TestCase;
use WebLoader\Compiler;
use WebLoader\FileCollection;
use WebLoader\Nette\CssLoader;
use WebLoader\Nette\LoaderFactory;


class WebLoaderTest extends TestCase
{
	private Compiler $compiler;
	private LoaderFactory $factory;
	private IRequest $request;


	protected function setUp(): void
	{
		$files = new FileCollection(__DIR__ . '/../fixtures');
		$files->addFile('style.css');
		$this->compiler = Compiler::createCssCompiler($files, __DIR__ . '/../temp', 'cssTest');

		$this->request = Mockery::mock(IRequest::class);
		$container = Mockery::mock(Container::class);
		$container->shouldReceive('getByType')->with(IRequest::class)->andReturnUsing(fn(): IRequest => $this->request);

		$this->factory = new LoaderFactory([], 'webloader', $container);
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


	public function testEachRequestStartsClean(): void
	{
		$this->assertStringContainsString('<link', $this->render('render'));
		$this->assertSame('', $this->render('render'));

		// a long-running worker (FrankenPHP, RoadRunner) handles the next request with the same services
		$this->request = Mockery::mock(IRequest::class);
		$this->assertStringContainsString('<link', $this->render('render'), 'A new request must render the batch again.');
		$this->assertSame('', $this->render('render'));
	}


	public function testVersionIsContentHash(): void
	{
		$url = $this->renderVersioned();
		$path = (string) $this->compiler->generate()?->getPath();
		$this->assertSame('?' . substr(md5(FileSystem::read($path)), 0, 12), strstr($url, '?'));

		// a deploy: the same content, newer files
		touch($path, time() + 10);
		$this->compiler->enableDebugging(); // regenerated anyway
		$this->assertSame($url, $this->renderVersioned(), 'The same content must keep the URL, so browsers keep their cache.');
	}


	public function testChangedContentChangesVersion(): void
	{
		$url = $this->renderVersioned();
		$this->compiler->addFilter(fn(string $code): string => $code . '/* changed */');
		$this->compiler->enableDebugging();
		$this->assertNotSame($url, $this->renderVersioned());
	}


	private function renderVersioned(): string
	{
		$this->request = Mockery::mock(IRequest::class); // a new request each time
		$loader = new CssLoader($this->compiler, $this->factory, '/webtemp', true);
		ob_start();
		$loader->renderUrl();
		return trim((string) ob_get_clean());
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
