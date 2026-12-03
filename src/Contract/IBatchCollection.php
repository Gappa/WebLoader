<?php

declare(strict_types=1);

namespace WebLoader\Contract;


interface IBatchCollection
{
	/** @return array<int|string, mixed> */
	function getBatches(): array;

	/** @param array<int|string, string> $batch */
	function addBatch(string $type, string $name, array $batch): void;
}
