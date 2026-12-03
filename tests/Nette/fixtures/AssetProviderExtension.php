<?php
declare(strict_types=1);

namespace WebLoader\Test\Nette\fixtures;

use Nette\DI\CompilerExtension;
use WebLoader\Contract\IWebloaderAssetProvider;

class AssetProviderExtension extends CompilerExtension implements IWebloaderAssetProvider
{
	/** @param array<string, array<mixed>> $assets */
	public function __construct(
		private array $assets,
	) {
	}


	public function getWebloaderAssets(): array
	{
		return $this->assets;
	}
}
