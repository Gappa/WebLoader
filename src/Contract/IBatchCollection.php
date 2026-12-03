<?php

declare(strict_types=1);

namespace WebLoader\Contract;


interface IBatchCollection
{
	/** @return array<string, array<string, array<string, mixed>>> type => name => batch config */
	function getBatches(): array;

	/** @param array<string, mixed> $batch */
	function addBatch(string $type, string $name, array $batch): void;
}
