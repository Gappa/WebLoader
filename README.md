WebLoader
=========

Combines, filters and caches CSS and JS files for [Nette Framework](https://nette.org) applications.

Original author: [Jan Marek](https://github.com/janmarek), maintained by [Gappa](https://github.com/Gappa). License: MIT.

Requirements: PHP 8.5+, Nette 3.2+.


Installation
------------

This fork is not published on Packagist under its own name, it replaces `janmarek/webloader` through a VCS
repository. Add the repository to the `composer.json` of your project:

```json
{
	"repositories": [
		{"type": "vcs", "url": "https://github.com/Gappa/WebLoader"}
	]
}
```

and require the package:

```
composer require janmarek/webloader:^8.0
```

Optional packages, depending on the filters you use:

| Package | For |
|---|---|
| `tubalmartin/cssmin` | `CssMinFilter` |
| `tedivm/jshrink` | `JsMinFilter` |
| `wikimedia/less.php` | `LessFilter` |
| `scssphp/scssphp` | `ScssFilter` |
| `symfony/console` | `webloader:generate` command |


Configuration
-------------

Register the extension in your `config.neon`:

```neon
extensions:
	webloader: WebLoader\Nette\Extension(%wwwDir%, %debugMode%)

services:
	cssUrlsFilter: WebLoader\Filter\CssUrlsFilter(%wwwDir%)
	lessFilter: WebLoader\Filter\LessFilter
	cssMinFilter: WebLoader\Filter\CssMinFilter(ignoreMinified: true)
	jsMinFilter: WebLoader\Filter\JsMinFilter(ignoreMinified: true)

webloader:
	css:
		default:
			files:
				- style.css
				- {files: ["*.css", "*.less"], from: components}   # Nette\Utils\Finder
			fileFilters:
				- @lessFilter
				- @cssUrlsFilter
				- @cssMinFilter
			watchFiles:   # files that are not loaded, but invalidate the batch; LESS/SCSS imports are tracked automatically
				- {files: ["*.json"], in: config}

	js:
		default:
			files:
				- %wwwDir%/js/netteForms.js
				- web.js
			fileFilters:
				- @jsMinFilter
```

Each batch (`css: default`, `js: default`, ...) is compiled into one file in `tempDir`. Relative paths in `files`
and `watchFiles` are resolved against `sourceDir`.

### Batch options

Every option can be set per batch, or for all batches of a type in `cssDefaults` / `jsDefaults`:

| Option | Default | |
|---|---|---|
| `sourceDir` | `%wwwDir%/css`, `%wwwDir%/js` | base directory of relative paths |
| `tempDir` | `%wwwDir%/webtemp` | where the generated files are written, must exist and be writable |
| `tempPath` | `webtemp` | URL path of `tempDir`, relative to the base path |
| `files` | `[]` | files to load, paths or `{files: [...], from/in: dir, exclude: [...]}` |
| `watchFiles` | `[]` | files that invalidate the batch when changed, not loaded; not needed for LESS/SCSS imports |
| `filters` | `[]` | filters applied to the joined content of the batch |
| `fileFilters` | `[]` | filters applied to each file separately |
| `checkLastModified` | `true` | regenerate when a file or watch file changes |
| `debug` | `false` | regenerate on every request |
| `async`, `defer` | `false` | attributes of the `<script>` element |
| `module` | `false` | `<script type="module">`, for ES modules (always deferred by the browser) |
| `nonce` | `null` | CSP nonce; taken from the `Content-Security-Policy` header when not set |
| `absoluteUrl` | `false` | absolute URLs instead of paths |
| `namingConvention` | default convention | service naming the generated files, `IOutputNamingConvention` |

```neon
webloader:
	jsDefaults:
		defer: true
	js:
		default:
			files: [web.js]
		analytics:
			files: [analytics.js]
			defer: false   # a batch can override the defaults, including with false
```

`debugger: true` (default `%debugMode%`) adds a Tracy panel with the loaded and imported files and their sizes.


Usage
-----

Create the components from `LoaderFactory`:

```php
use Nette\DI\Attributes\Inject;
use WebLoader\Nette\CssLoader;
use WebLoader\Nette\JavaScriptLoader;
use WebLoader\Nette\LoaderFactory;

abstract class BasePresenter extends Nette\Application\UI\Presenter
{
	#[Inject]
	public LoaderFactory $webLoader;


	protected function createComponentCss(): CssLoader
	{
		return $this->webLoader->createCssLoader('default');
	}


	protected function createComponentJs(): JavaScriptLoader
	{
		return $this->webLoader->createJavaScriptLoader('default');
	}
}
```

```latte
{control css}          {* <link rel="stylesheet" type="text/css" href="/webtemp/default-5b0ef1e930d8.css?3f1c2a9b7d04"> *}
{control js}           {* <script defer src="/webtemp/default-7b8adc8e2075.js?9e2d41c0a6b3"></script> *}
{control css:inline}   {* <style>...</style> *}
{control css:url}      {* only the URL, e.g. for <link rel="preload"> *}
```

The `?3f1c2a9b7d04` query is a hash of the content, so browsers download the file again only when it changes.
`createCssLoader($name, appendLastModified: false)` leaves the query out (and with it the cache-busting). `CssLoader` also has
`setMedia()`, `setTitle()`, `setType()` and `setAlternate()`.

**A batch is printed only once per request.** When several components want the same batch (e.g. every card in a list
renders the styles of the card), only the first one prints the `<link>` or the inline content, the others print
nothing. The URL (`{control css:url}`) is printed every time and does not count as rendered. The rendered batches
are tracked per HTTP request object, so long-running workers (FrankenPHP, RoadRunner, Swoole) that keep the services
and replace the `http.request` service for each request work too.


Filters
-------

`filters` get the joined content of the batch, `fileFilters` get each file; both run in the order given and must
return a string. A filter implements `WebLoader\Contract\IFilter` or `IFileFilter`, or it is any callable with the same
signature:

```php
final class BannerFilter implements WebLoader\Contract\IFilter
{
	public function __invoke(string $code, WebLoader\Compiler $compiler): string
	{
		return "/* built by WebLoader */\n" . $code;
	}
}

// IFileFilter: __invoke(string $code, Compiler $compiler, string $file): string
```

The filters that need the file name (compilers of LESS, SCSS, ..., `CssUrlsFilter`) are file filters only, adding
them to `filters` throws an exception.

A file filter that loads other files (imports) reports them by `$compiler->addDependency($path)`, as `LessFilter` and
`ScssFilter` do. The Tracy panel counts them as sources; with the DI extension they are kept in `%tempDir%/webloader`,
so they are known also when the file is not compiled in the request.

| Filter | |
|---|---|
| `CssUrlsFilter($docRoot, $basePath = '/')` | rewrites relative `url()` to absolute paths (file filter) |
| `Nette\CssUrlFilter($docRoot, IRequest)` | the same with the base path of the current request |
| `CssMinFilter(ignoreMinified: false)` | minifies CSS; with `ignoreMinified`, `*.min.css` files are kept as they are |
| `JsMinFilter(ignoreMinified: false)` | minifies JS; with `ignoreMinified`, `*.min.js` files are kept as they are |
| `LessFilter` | compiles `*.less` files with less.php (file filter) |
| `LessBinFilter($bin = 'lessc', $env = [])` | compiles `*.less` files with the `lessc` binary (file filter) |
| `ScssFilter` | compiles `*.scss` files with scssphp (file filter) |
| `StylusFilter($bin = 'stylus')` | compiles `*.styl` files with the `stylus` binary (file filter) |
| `EsbuildFilter($bin = 'esbuild', bundle: true, minify: false, ...)` | bundles JS/TS files with their `import`s by esbuild (file filter), see below |
| `TypeScriptFilter($bin = 'tsc', $env = [], $target = 'ES2020')` | compiles `*.ts` files with `tsc` (file filter) |
| `VariablesFilter(['name' => 'value'])` | replaces `{{$name}}`, delimiters can be changed by `setDelimiter()` |

Filters that compile a file (LESS, SCSS) should come first in `fileFilters`, so that the following ones (URLs,
minification) get CSS. `CssMinFilter`, `JsMinFilter` and `VariablesFilter` work as both kinds.


### Bundling JavaScript with esbuild

`EsbuildFilter` does for JavaScript what `@import` does in LESS: the imported modules (also from `node_modules`)
are joined into the file, and changes in them regenerate the batch. It needs the
[esbuild](https://esbuild.github.io) binary, a single executable without dependencies:

```
npm install --save-dev esbuild                 # node_modules/.bin/esbuild
curl -fsSL https://esbuild.github.io/dl/latest | sh   # or just download ./esbuild for the current platform
```

```js
// www/js/web.js
import { initGallery } from './gallery.js';
import naja from 'naja';
initGallery();
naja.initialize();
```

```neon
services:
	esbuild: WebLoader\Filter\EsbuildFilter(%appDir%/../node_modules/.bin/esbuild, minify: true)

webloader:
	js:
		default:
			files: [web.js]   # only the entry points, not the imported modules
			fileFilters: [@esbuild]
			defer: true
```

The parameters are the path to the binary, `bundle` (`false` only transforms and minifies the file, e.g. instead of
`JsMinFilter`), `minify`, `format` (`iife` by default when bundling, `esm` for `module: true`), `target` (`es2020`),
`options` with other command line options (e.g. `['--external:jquery', '--sourcemap=inline']`) and `env`.
TypeScript (`.ts`, `.tsx`) and JSX are compiled too.

When bundling, the file is wrapped in a function, so its top-level functions and variables are no longer global.
Old scripts relying on that should stay in a batch without the filter, or be minified with `bundle: false`.


Generated files
---------------

With the DI extension the file name is `<batch>-<hash>.<css|js>`, where the hash depends on the list of files and
watch files only. The URL gets the hash of the content as its query, so a deploy that changes only the modification
times does not make browsers download the files again. A batch is regenerated when a file or a watch
file is newer than the generated file (`checkLastModified`), always in `debug` mode. Files are written atomically.

The files imported by the filters (`LessFilter`, `ScssFilter`, or any filter calling `$compiler->addDependency()`)
regenerate the batch too, without listing them in `watchFiles`. They are known from the last compilation, kept in
`%tempDir%/webloader`; for files generated by an older version, run `webloader:generate --force` once.

To generate all batches ahead, e.g. during a deploy, register the command in your Symfony Console application
(with [contributte/console](https://github.com/contributte/console) it is found automatically):

```
php bin/console webloader:generate           # generates outdated batches
php bin/console webloader:generate --force   # regenerates all of them
```

In the console there is no HTTP request, so filters that use its base path (`Nette\CssUrlFilter`, or your own using
`IRequest`) get the one of the fake request. With contributte/console, set it to the real URL of the site, including
the subdirectory and **the trailing slash**, otherwise `url()` in CSS points to the root of the domain:

```neon
console:
	url: https://www.example.com/subdirectory/   # without the trailing slash the base path would be just "/"
```

The generated files are reused by the web, so after fixing it run `webloader:generate --force`.


Batches from other extensions
-----------------------------

A DI extension can provide its own batches by implementing `IWebloaderAssetProvider`:

```php
final class GalleryExtension extends Nette\DI\CompilerExtension implements WebLoader\Contract\IWebloaderAssetProvider
{
	public function getWebloaderAssets(): array
	{
		return [
			'css' => ['gallery' => ['files' => [__DIR__ . '/assets/gallery.css']]],
			'js' => ['gallery' => ['files' => [__DIR__ . '/assets/gallery.js'], 'defer' => true]],
		];
	}
}
```

Only `css` and `js` batches can be provided; the defaults belong to the application config.


Without the DI extension
------------------------

The compiler can be used on its own:

```php
$files = new WebLoader\FileCollection(__DIR__ . '/www/css');
$files->addFiles(['style.css', 'print.css']);
$files->addWatchFiles(Nette\Utils\Finder::findFiles('*.less')->from(__DIR__ . '/www/css'));

$compiler = WebLoader\Compiler::createCssCompiler($files, __DIR__ . '/www/webtemp', 'default');
$compiler->addFileFilter(new WebLoader\Filter\LessFilter);
$compiler->addFileFilter(new WebLoader\Filter\CssMinFilter);

$file = $compiler->generate();   // WebLoader\File|null
echo $file?->getFileName();
```


Development
-----------

```
composer qa       # coding style (DressCode), PHPStan and tests
composer cs-fix   # fixes the coding style
```

See [CHANGELOG.md](CHANGELOG.md) for the changes between versions.
