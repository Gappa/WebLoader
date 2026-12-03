<?php

declare(strict_types=1);

namespace WebLoader\Test\Nette\fixtures;

use Nette\DI\CompilerExtension;
use WebLoader\Contract\IWebloaderAssetProvider;


class AssetProviderExtension extends CompilerExtension implements IWebloaderAssetProvider
{
	public function __construct(
		/** @var array<string, array<mixed>> */
		private array $assets,
	) {
	}


	public function getWebloaderAssets(): array
	{
		return $this->assets;
	}
}
