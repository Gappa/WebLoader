<?php

declare(strict_types=1);

namespace WebLoader\Nette;

use Nette\Utils\FileSystem;
use Nette\Utils\Html;
use WebLoader\File;


/**
 * JavaScript loader
 *
 * @author Jan Marek
 * @license MIT
 */
class JavaScriptLoader extends WebLoader
{
	public function getElement(File $file): Html
	{
		$el = $this->createElement();
		$el->setAttribute('async', $this->getCompiler()->isAsync());
		// a module is always deferred, the attribute would only be noise
		$el->setAttribute('defer', $this->getCompiler()->isDefer() && !$this->getCompiler()->isModule());
		$el->setAttribute('nonce', $this->getCompiler()->getNonce());
		$el->setAttribute('src', $this->getGeneratedFilePath($file));

		return $el;
	}


	public function getInlineElement(File $file): Html
	{
		$el = $this->createElement();
		$el->setAttribute('nonce', $this->getCompiler()->getNonce());
		$el->setHtml(FileSystem::read($file->getPath()));

		return $el;
	}


	private function createElement(): Html
	{
		return Html::el('script', ['type' => $this->getCompiler()->isModule() ? 'module' : null]);
	}
}
