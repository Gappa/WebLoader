<?php

declare(strict_types=1);

namespace WebLoader\Contract;


interface IWebloaderAssetProvider
{
	/** @return array<string, array<mixed>> */
	function getWebloaderAssets(): array;
}
