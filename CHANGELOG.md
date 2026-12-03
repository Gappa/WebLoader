Changelog
=========

8.0.0 (unreleased)
------------------

### Requirements and backward incompatible changes

- PHP 8.5+ is required. Minimum versions of the dependencies are raised to those that run on PHP 8.5:
  nette/application and nette/di 3.2.8, nette/utils 4.1, nette/schema 1.4, latte 3.0.24, tracy 2.11.
- `symfony/console` for the `webloader:generate` command must be 6.4.4+ (7 and 8 are supported); older versions
  ignored `#[AsCommand]` and the command had no name.
- The abandoned `nette/finder` dependency is dropped; `Nette\Utils\Finder` from nette/utils is used.
- Names of the generated files change once: each batch gets its own naming convention with the batch name as
  prefix, and the hash depends on the list of files and watch files, no longer on their modification times.
- The URL query is a hash of the content instead of the modification time (`File::getContentHash()`), so a deploy
  that only touches the files does not make browsers download them again. With `appendLastModified: false` there
  is no cache-busting at all now, as the file name no longer changes with the modification times.
- `LoaderFactory` no longer changes the prefix of the naming convention. A custom `namingConvention` from the
  config is used as is.
- Asset providers (`IWebloaderAssetProvider`) may define only `css` and `js` batches; other keys throw
  `CompilationException`.
- `TypeScriptFilter` compiles to `ES2020` by default (was `ES5`), the target is the third constructor parameter.
- Methods of the interfaces are declared without the `public` keyword (Nette coding standard); this does not
  affect implementations.
- The `kdyby.console.command` tag of the generate command is removed.
- `Extension` no longer takes `$appDir`: register it as `WebLoader\Nette\Extension(%wwwDir%, %debugMode%)`
  (or `new Extension($wwwDir, $debugMode)`). `Diagnostics\Panel` has no constructor parameter.
- An invalid entry in `files` / `watchFiles` (neither a path nor `{files, in|from}`) throws `CompilationException`
  instead of being silently ignored.
- A filter that does not return a string throws `CompilationException` naming the filter, instead of a `TypeError`.
- `Compiler::addFilter()` (`filters` in the config) rejects filters that only filter single files and need the file
  name (`LessFilter`, `ScssFilter`, `CssUrlsFilter`, ...); they failed or did nothing there before. Use them in
  `fileFilters`.
- `LoaderFactory` no longer takes `IRequest` in its constructor, it reads the current request from the container
  (relevant only when the factory is created by hand).
- The second parameter of the built-in filters is named `$compiler` (some had `$loader`), matters only for calls
  with named arguments.

### Fixed

- A batch can override a default with `false` (e.g. `async: false` when `jsDefaults` has `async: true`).
- css and js batches with the same name no longer share their `tempPath`.
- The prefix of a generated file no longer depends on which loaders were created before, and `webloader:generate`
  and the Tracy panel generate the same files as the web.
- `{control css:url}` is printed every time and does not block a later `{control css}`; `renderInline()` and
  `renderUrl()` no longer change the render mode of the component.
- Long-running workers (FrankenPHP, RoadRunner, Swoole): batches are rendered again in every request and URLs use
  the current request; before, nothing was rendered after the first request.
- Generated files are written atomically, a concurrent request never reads a half-written file.
- An unreadable source file throws `FileNotFoundException` with its path instead of a `TypeError`; a deleted
  watch file is skipped.
- `FileCollection::addWatchFiles()` accepts `Nette\Utils\Finder` (`SplFileInfo`) like `addFiles()`.
- `CssUrlsFilter` keeps `url(#fragment)` references (SVG gradients, filters).
- `LessFilter` compiles the given code, so the output of previous file filters is no longer lost.
- `LessBinFilter`, `StylusFilter` and `TypeScriptFilter`: no deadlock with large output, the binaries get the real
  environment (`$_ENV` is empty with `variables_order=GPCS`), the Stylus include directory is escaped.
- `TypeScriptFilter` uses `--outFile` with a temporary file instead of `--out` and no longer writes `.js` next to
  the source.
- `VariablesFilter`: variables named `variables`, `startVariable` or `endVariable` work.
- Batches from asset providers are normalized like those from the application config.
- Tracy panel: the files imported by LESS/SCSS count as sources and are listed separately, so the ratio no longer
  shows the output bigger than its sources when a file imports others.

### Added

- `webloader:generate --force` regenerates all batches.
- Optional interfaces `Contract\IFilter` and `Contract\IFileFilter`, implemented by the built-in filters; any callable
  still works.
- `Compiler::isDebugging()`.
- `EsbuildFilter` bundles JavaScript/TypeScript with esbuild: resolves the `import`s (reported as dependencies),
  optionally minifies.
- `module: true` in a JS batch prints `<script type="module">` (also inline), for ES modules.
- The files imported by the filters (LESS/SCSS imports) regenerate the batch when they change, they no longer have to
  be listed in `watchFiles`. Note that the Finder masks in `watchFiles` are evaluated when the DI container is built,
  so a partial added later was not watched before the container was rebuilt.
- `Compiler::addDependency()` for filters to report the files they load (`LessFilter` and `ScssFilter` report their
  imports), `File::getDependencies()`, and `Compiler::setMetadataDir()` to keep them between requests (set by the DI
  extension to `%tempDir%/webloader`).

### Development

- DressCode instead of PHP_CodeSniffer, the Nette coding standard; PHPStan level 10; PHPUnit 13.
- GitHub Actions run the coding style check, PHPStan and the tests with the highest and the lowest dependencies.
