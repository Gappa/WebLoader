<?php

declare(strict_types=1);

namespace WebLoader\Contract;


/**
 * @author Jan Marek
 */
interface IFileCollection
{
	function getRoot(): string;

	/** @return list<string> */
	function getFiles(): array;

	/** @return list<string> */
	function getWatchFiles(): array;
}
